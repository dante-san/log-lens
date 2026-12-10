<?php

namespace Laxmidhar\LogLens\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\File;
use Laxmidhar\LogLens\Services\LogParser;

class LogLensController extends Controller
{
    private int $maxEntries;
    private LogParser $parser;

    public function __construct(LogParser $parser)
    {
        $this->parser = $parser;
        $this->maxEntries = config('loglens.max_entries', 500);
    }

    public function index(Request $request)
    {
        $logsPath = storage_path('logs');

        if (!File::exists($logsPath)) {
            File::makeDirectory($logsPath, 0755, true);
        }

        $logFiles = $this->getLogFiles($logsPath);

        if (empty($logFiles)) {
            File::put($logsPath . '/laravel.log', '');
            $logFiles = [$logsPath . '/laravel.log'];
        }

        $currentFile = $request->get('file');
        if ($currentFile) {
            $currentFile = $logsPath . '/' . basename($currentFile);
            if (!in_array($currentFile, $logFiles)) {
                $currentFile = $logFiles[0];
            }
        } else {
            $currentFile = $logFiles[0];
        }

        $fileSizes = [];
        foreach ($logFiles as $file) {
            $fileSizes[$file] = $this->formatBytes(File::size($file));
        }

        $page = max(1, (int) $request->get('page', 1));
        $filters = [
            'level' => strtolower((string) $request->get('level', 'all')),
            'search' => (string) $request->get('search', ''),
            'date' => (string) $request->get('date', ''),
        ];

        $result = $this->parser->parse($currentFile, $filters, $page, $this->maxEntries);
        $stats = $this->parser->stats($currentFile);

        return view('loglens::index', [
            'logFiles'    => $logFiles,
            'currentFile' => $currentFile,
            'fileSizes'   => $fileSizes,
            'logEntries'  => $result['entries'],
            'stats'       => $stats,
            'totalPages'  => $result['total_pages'],
            'currentPage' => $result['current_page'],
            'totalEntries' => $result['total'] ?? 0,
            'filters' => $filters,
        ]);
    }

    public function clear(Request $request, $file = null)
    {
        $logsPath = storage_path('logs');
        $filePath = $logsPath . '/' . basename($file ?? 'laravel.log');

        if (File::exists($filePath)) {
            File::put($filePath, '');
            return redirect()->route('loglens.index', ['file' => basename($filePath)])
                ->with('success', 'Log file cleared successfully!');
        }

        return redirect()->route('loglens.index')->with('error', 'Log file not found!');
    }

    public function download($file = null)
    {
        $logsPath = storage_path('logs');
        $filePath = $logsPath . '/' . basename($file ?? 'laravel.log');

        if (File::exists($filePath)) {
            return response()->download($filePath);
        }

        return redirect()->route('loglens.index')->with('error', 'Log file not found!');
    }

    public function upload(Request $request)
    {
        $request->validate([
            'logFile' => 'required|file|mimes:log,txt|max:' . (int) config('loglens.upload_max_kb', 10240),
        ]);

        $file = $request->file('logFile');
        $name = pathinfo((string) $file->getClientOriginalName(), PATHINFO_FILENAME);
        $extension = strtolower((string) $file->getClientOriginalExtension());

        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $name) ?: 'loglens';
        $filename = $safeName . '-' . now()->format('YmdHis') . '.' . $extension;

        $file->move(storage_path('logs'), $filename);

        return response()->json([
            'success'  => true,
            'filename' => $filename,
            'message'  => "Log file '{$filename}' uploaded successfully!"
        ]);
    }

    private function getLogFiles(string $path): array
    {
        $files = array_merge(
            File::glob($path . '/*.log'),
            File::glob($path . '/*.txt')
        );
        usort($files, fn($a, $b) => File::lastModified($b) - File::lastModified($a));
        return $files;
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
