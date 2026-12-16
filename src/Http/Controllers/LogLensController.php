<?php

namespace Laxmidhar\LogLens\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Laxmidhar\LogLens\LogLens;
use Laxmidhar\LogLens\Services\LogParser;
use Laxmidhar\LogLens\Support\ViewState;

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
        $filters = $this->filtersFrom($request);
        $view = $request->query('view') === 'groups' ? 'groups' : 'entries';

        $result = $this->parser->parse(
            $currentFile,
            $filters + ['groups' => $view === 'groups'],
            $view === 'groups' ? 1 : $page,
            $this->maxEntries
        );
        $stats = $this->parser->stats($currentFile);

        $selectedEntry = null;
        if ($request->filled('entry') && ctype_digit((string) $request->query('entry'))) {
            $selectedEntry = $this->parser->entryAt($currentFile, (int) $request->query('entry'));
        }

        $total = (int) ($result['total'] ?? 0);
        $currentPage = (int) $result['current_page'];

        $ui = new ViewState([
            'file' => basename($currentFile),
            'view' => $view,
            'level' => $filters['level'],
            'search' => $filters['search'],
            'regex' => $filters['regex'],
            'from' => $filters['from'],
            'to' => $filters['to'],
            'group' => $filters['group'],
            'page' => $currentPage,
        ]);

        $liveInterval = max(0, (int) config('loglens.live_interval', 5));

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
            'hasFilters' => $this->hasFilters($filters),
            'selectedEntry' => $selectedEntry,
            'canUpload' => (bool) config('loglens.allow_upload', true),
            'canClear' => (bool) config('loglens.allow_clear', true),
            'uploadMaxKb' => (int) config('loglens.upload_max_kb', 10240),
            'showProductionWarning' => (bool) config('loglens.production_warning', true)
                && app()->environment('production')
                && !LogLens::isProtected(),

            // Added in 1.2.
            'ui' => $ui,
            'view' => $view,
            'groups' => $result['groups'] ?? [],
            'groupCount' => (int) ($result['group_count'] ?? 0),
            'otherGroups' => (int) ($result['other_groups'] ?? 0),
            'timeline' => $result['timeline'] ?? ['unit' => 'hour', 'buckets' => [], 'max' => 0],
            'searchError' => $result['error'] ?? null,
            'canDelete' => $this->canDelete(),
            'fileSize' => is_file($currentFile) ? (int) filesize($currentFile) : 0,
            'liveInterval' => ($view === 'entries' && $currentPage === 1) ? $liveInterval : 0,
            'groupLabel' => $filters['group'] !== '' && isset($result['entries'][0])
                ? $result['entries'][0]['text'] : null,
        ]);
    }

    /**
     * One full entry as JSON, used by the detail panel. "html" holds the panel body.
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

        return response()->json([
            'entry' => $entry,
            'html' => view('loglens::partials.detail-body', [
                'entry' => $entry,
                'currentFile' => $file,
            ])->render(),
        ]);
    }

    /**
     * Entries written since the page loaded, for Live mode.
     */
    public function tail(Request $request)
    {
        $file = $this->resolveFile($request->query('file'));
        $after = (string) $request->query('after', '');

        if ($file === null || !ctype_digit($after)) {
            return response()->json(['message' => 'This file could not be found.'], 404);
        }

        $filters = $this->filtersFrom($request);
        $result = $this->parser->tail($file, (int) $after, $filters);

        $ui = new ViewState([
            'file' => basename($file),
            'level' => $filters['level'],
            'search' => $filters['search'],
            'regex' => $filters['regex'],
            'from' => $filters['from'],
            'to' => $filters['to'],
        ]);

        return response()->json([
            'count' => $result['count'],
            'size' => $result['size'],
            'reset' => $result['reset'],
            'html' => $result['entries'] === [] ? '' : view('loglens::partials.rows', [
                'logEntries' => $result['entries'],
                'ui' => $ui,
            ])->render(),
        ]);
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

    public function delete(Request $request, $file)
    {
        abort_unless($this->canDelete(), 403, 'Deleting log files is turned off.');

        $filePath = $this->resolveFile($file);

        if ($filePath !== null && File::delete($filePath)) {
            return redirect()->route('loglens.index')->with('success', basename($filePath) . ' was deleted.');
        }

        return redirect()->route('loglens.index')->with('error', 'Log file not found!');
    }

    public function download(Request $request, $file = null)
    {
        $filePath = $this->resolveFile($file ?? 'laravel.log');

        if ($filePath === null) {
            return redirect()->route('loglens.index')->with('error', 'Log file not found!');
        }

        $filters = $this->filtersFrom($request);
        if (!$this->hasFilters($filters)) {
            return response()->download($filePath);
        }

        // Only the entries that match the filters on screen.
        $name = pathinfo($filePath, PATHINFO_FILENAME) . '-filtered.log';

        return response()->streamDownload(function () use ($filePath, $filters) {
            foreach ($this->parser->matching($filePath, $filters) as $entry) {
                echo $this->parser->toText($entry);
            }
        }, $name, ['Content-Type' => 'text/plain; charset=UTF-8']);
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

    /**
     * Filters from the address. "date" (from 1.0) becomes a from/to range for the whole day.
     *
     * @return array{level:string, search:string, regex:string, date:string, from:string, to:string, group:string}
     */
    private function filtersFrom(Request $request): array
    {
        $date = (string) $request->query('date', '');
        $from = (string) $request->query('from', '');
        $to = (string) $request->query('to', '');

        if ($date !== '' && $from === '' && $to === '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $from = $date . 'T00:00';
            $to = $date . 'T23:59';
        }

        return [
            'level' => strtolower((string) $request->query('level', 'all')) ?: 'all',
            'search' => (string) $request->query('search', ''),
            'regex' => $request->query('regex') === '1' ? '1' : '',
            'date' => $date,
            'from' => $this->cleanTime($from),
            'to' => $this->cleanTime($to),
            'group' => preg_match('/^[a-f0-9]{12}$/', (string) $request->query('group', '')) ? (string) $request->query('group') : '',
        ];
    }

    private function cleanTime(string $value): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2})?$/', $value) ? $value : '';
    }

    /**
     * @param array<string, string> $filters
     */
    private function hasFilters(array $filters): bool
    {
        return $filters['level'] !== 'all'
            || $filters['search'] !== ''
            || $filters['date'] !== ''
            || ($filters['from'] ?? '') !== ''
            || ($filters['to'] ?? '') !== ''
            || ($filters['group'] ?? '') !== '';
    }

    private function canDelete(): bool
    {
        $setting = config('loglens.allow_delete');

        return (bool) ($setting ?? config('loglens.allow_clear', true));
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
