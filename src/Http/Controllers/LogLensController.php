<?php

namespace Laxmidhar\LogLens\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Laxmidhar\LogLens\LogLens;
use Laxmidhar\LogLens\Services\LogParser;

class LogLensController extends Controller
{
    private int $maxEntries;
    private LogParser $parser;

    public function __construct(LogParser $parser)
    {
        $this->parser = $parser;
        $this->maxEntries = max(1, (int) config('loglens.max_entries', 500));
    }

    public function index(Request $request)
    {
        $logsPath = $this->logsPath();
        $logFiles = $this->getLogFiles($logsPath);

        // Nothing is created on disk any more; a missing file just shows an empty page.
        $currentFile = $this->resolveFile($request->query('file'))
            ?? ($logFiles[0] ?? $logsPath . '/laravel.log');

        $fileSizes = [];
        foreach ($logFiles as $file) {
            $fileSizes[$file] = $this->formatBytes((int) @filesize($file));
        }

        $page = max(1, (int) $request->query('page', 1));
        $filters = [
            'level' => strtolower((string) $request->query('level', 'all')) ?: 'all',
            'search' => (string) $request->query('search', ''),
            'date' => (string) $request->query('date', ''),
        ];

        $result = $this->parser->parse($currentFile, $filters, $page, $this->maxEntries);
        $stats = $this->parser->stats($currentFile);

        $selectedEntry = null;
        if ($request->filled('entry') && ctype_digit((string) $request->query('entry'))) {
            $selectedEntry = $this->parser->entryAt($currentFile, (int) $request->query('entry'));
        }

        $total = (int) ($result['total'] ?? 0);
        $currentPage = (int) $result['current_page'];

        return view('loglens::index', [
            // Variables from 1.0, kept for views published from that version.
            'logFiles' => $logFiles,
            'currentFile' => $currentFile,
            'fileSizes' => $fileSizes,
            'logEntries' => $result['entries'],
            'stats' => $stats,
            'totalPages' => $result['total_pages'],
            'currentPage' => $currentPage,
            'totalEntries' => $total,
            'filters' => $filters,

            // Added in 1.1.
            'version' => LogLens::VERSION,
            'levels' => LogParser::LEVELS,
            'pages' => $this->pageWindow($currentPage, (int) $result['total_pages']),
            'firstItem' => $total === 0 ? 0 : ($currentPage - 1) * $this->maxEntries + 1,
            'lastItem' => min($total, $currentPage * $this->maxEntries),
            'fileTotal' => array_sum($stats),
            'hasFiles' => !empty($logFiles),
            'hasFilters' => $filters['level'] !== 'all' || $filters['search'] !== '' || $filters['date'] !== '',
            'selectedEntry' => $selectedEntry,
            'canUpload' => (bool) config('loglens.allow_upload', true),
            'canClear' => (bool) config('loglens.allow_clear', true),
            'uploadMaxKb' => (int) config('loglens.upload_max_kb', 10240),
            'showProductionWarning' => (bool) config('loglens.production_warning', true)
                && app()->environment('production')
                && !LogLens::isProtected(),
        ]);
    }

    /**
     * One full entry as JSON, used by the detail panel.
     */
    public function entry(Request $request)
    {
        $file = $this->resolveFile($request->query('file'));
        $offset = (string) $request->query('offset', '');

        $entry = ($file !== null && ctype_digit($offset))
            ? $this->parser->entryAt($file, (int) $offset)
            : null;

        if ($entry === null) {
            return response()->json(['message' => 'This entry could not be found. The file may have changed.'], 404);
        }

        $entry['relative'] = $this->relativeTime($entry['timestamp']);

        return response()->json(['entry' => $entry]);
    }

    public function clear(Request $request, $file = null)
    {
        abort_unless((bool) config('loglens.allow_clear', true), 403, 'Clearing log files is turned off.');

        $filePath = $this->resolveFile($file ?? 'laravel.log');

        if ($filePath !== null) {
            File::put($filePath, '');

            return redirect()->route('loglens.index', ['file' => basename($filePath)])
                ->with('success', 'Log file cleared successfully!');
        }

        return redirect()->route('loglens.index')->with('error', 'Log file not found!');
    }

    public function download($file = null)
    {
        $filePath = $this->resolveFile($file ?? 'laravel.log');

        if ($filePath !== null) {
            return response()->download($filePath);
        }

        return redirect()->route('loglens.index')->with('error', 'Log file not found!');
    }

    public function upload(Request $request)
    {
        abort_unless((bool) config('loglens.allow_upload', true), 403, 'Uploading log files is turned off.');

        $request->validate([
            'logFile' => 'required|file|mimes:log,txt|max:' . (int) config('loglens.upload_max_kb', 10240),
        ]);

        $file = $request->file('logFile');
        $extension = strtolower((string) $file->getClientOriginalExtension());

        if (!in_array($extension, ['log', 'txt'], true)) {
            throw ValidationException::withMessages(['logFile' => 'Only .log and .txt files can be uploaded.']);
        }

        $name = pathinfo((string) $file->getClientOriginalName(), PATHINFO_FILENAME);
        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $name) ?: 'loglens';
        $filename = $safeName . '-' . now()->format('YmdHis') . '.' . $extension;

        File::ensureDirectoryExists($this->logsPath());
        $file->move($this->logsPath(), $filename);

        $message = "Log file '{$filename}' uploaded successfully!";

        if (!$request->expectsJson()) {
            return redirect()->route('loglens.index', ['file' => $filename])->with('success', $message);
        }

        return response()->json([
            'success' => true,
            'filename' => $filename,
            'message' => $message,
        ]);
    }

    private function logsPath(): string
    {
        return storage_path('logs');
    }

    /**
     * Turn a file name from the request into a full path, but only for files Log Lens lists.
     */
    private function resolveFile($name): ?string
    {
        if (!is_string($name) || $name === '') {
            return null;
        }

        $path = $this->logsPath() . '/' . basename($name);

        return in_array($path, $this->getLogFiles($this->logsPath()), true) ? $path : null;
    }

    /**
     * @return array<int, string>
     */
    private function getLogFiles(string $path): array
    {
        if (!is_dir($path)) {
            return [];
        }

        $files = array_merge(
            File::glob($path . '/*.log') ?: [],
            File::glob($path . '/*.txt') ?: []
        );

        usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));

        return $files;
    }

    /**
     * Page numbers to show, with null where pages are skipped: [1, null, 7, 8, 9, 10, 11, null, 40].
     *
     * @return array<int, int|null>
     */
    private function pageWindow(int $current, int $last): array
    {
        if ($last <= 9) {
            return range(1, max(1, $last));
        }

        $pages = [1];
        $start = max(2, $current - 2);
        $end = min($last - 1, $current + 2);

        if ($start > 2) {
            $pages[] = null;
        }
        for ($i = $start; $i <= $end; $i++) {
            $pages[] = $i;
        }
        if ($end < $last - 1) {
            $pages[] = null;
        }
        $pages[] = $last;

        return $pages;
    }

    private function relativeTime(string $timestamp): string
    {
        try {
            return Carbon::parse($timestamp)->diffForHumans();
        } catch (\Throwable) {
            return '';
        }
    }

    private function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, 2) . ' ' . $units[$i];
    }
}
