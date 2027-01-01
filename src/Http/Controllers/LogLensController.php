<?php

namespace Laxmidhar\LogLens\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Laxmidhar\LogLens\LogLens;
use Laxmidhar\LogLens\Services\LogFiles;
use Laxmidhar\LogLens\Services\LogParser;
use Laxmidhar\LogLens\Support\Filters;
use Laxmidhar\LogLens\Support\Json;
use Laxmidhar\LogLens\Support\ViewState;

class LogLensController extends Controller
{
    /** Choices in the "Per page" list. The max_entries setting is always one of them. */
    public const PER_PAGE = [25, 50, 100, 250, 500];

    private int $maxEntries;
    private LogParser $parser;

    public function __construct(LogParser $parser)
    {
        $this->parser = $parser;
        $this->maxEntries = max(1, (int) config('loglens.max_entries', 500));
    }

    public function index(Request $request)
    {
        // Read again here: Laravel keeps one controller for many requests (tests, Octane).
        $this->maxEntries = max(1, (int) config('loglens.max_entries', 500));
        $files = $this->files();
        $listed = $files->all();
        $logFiles = array_column($listed, 'path');

        // Nothing is created on disk; a missing file just shows an empty page.
        $current = $files->find($request->query('file')) ?? ($listed[0] ?? null);
        $currentFile = $current['path'] ?? $files->uploadPath() . '/laravel.log';
        $fileId = $current['id'] ?? 'laravel.log';

        $fileSizes = [];
        foreach ($listed as $file) {
            $fileSizes[$file['path']] = $this->formatBytes($file['size']);
        }

        $page = max(1, (int) $request->query('page', 1));
        $perPage = $this->perPage($request);
        $filters = Filters::fromRequest($request);
        $view = $request->query('view') === 'groups' ? 'groups' : 'entries';

        // A big file first shows its newest entries; the page then asks again with this header for the counts.
        $filling = $request->hasHeader('X-LogLens-Fill');
        $args = [$currentFile, $filters + ['groups' => $view === 'groups'], $view === 'groups' ? 1 : $page, $perPage];
        $result = $filling ? $this->parser->parse(...$args) : $this->parser->page(...$args, complete: false);
        $ready = (bool) ($result['ready'] ?? true);
        $statsReady = is_array($result['stats'] ?? null);
        $stats = $statsReady ? $result['stats'] : array_fill_keys(LogParser::LEVELS, 0);

        $selectedEntry = null;
        $asked = Filters::text($request, 'entry');
        if (ctype_digit($asked)) {
            $selectedEntry = $this->parser->entryAt($currentFile, (int) $asked);
        }

        $currentPage = (int) $result['current_page'];
        $shown = count($result['entries']);
        if ($ready) {
            $total = (int) ($result['total'] ?? 0);
            $totalPages = (int) $result['total_pages'];
        } else {
            // Not counted yet: what is known is this page and whether older entries exist.
            $total = ($currentPage - 1) * $perPage + $shown;
            $totalPages = $currentPage + (!empty($result['has_older']) ? 1 : 0);
        }

        $ui = new ViewState([
            'file' => $fileId,
            'view' => $view,
            'level' => $filters['level'],
            'search' => $filters['search'],
            'regex' => $filters['regex'],
            'from' => $filters['from'],
            'to' => $filters['to'],
            'group' => $filters['group'],
            'hide' => $filters['hide'],
            'page' => $currentPage,
            'per_page' => $perPage === $this->maxEntries ? null : $perPage,
        ]);

        $liveInterval = max(0, (int) config('loglens.live_interval', 5));

        return view('loglens::index', [
            // Variables from 1.0, kept for views published from that version.
            'logFiles' => $logFiles,
            'currentFile' => $currentFile,
            'fileSizes' => $fileSizes,
            'logEntries' => $result['entries'],
            'stats' => $stats,
            'totalPages' => $totalPages,
            'currentPage' => $currentPage,
            'totalEntries' => $total,
            'filters' => $filters,

            // Added in 1.3.
            'version' => LogLens::VERSION,
            'levels' => LogParser::LEVELS,
            'pages' => $ready ? $this->pageWindow($currentPage, $totalPages) : [],
            'firstItem' => $shown === 0 ? 0 : ($currentPage - 1) * $perPage + 1,
            'lastItem' => ($currentPage - 1) * $perPage + $shown,
            'fileTotal' => array_sum($stats),
            'hasFiles' => !empty($logFiles),
            'hasFilters' => Filters::active($filters),
            'selectedEntry' => $selectedEntry,
            'canUpload' => (bool) config('loglens.allow_upload', true),
            'canClear' => (bool) config('loglens.allow_clear', true),
            'uploadMaxKb' => $this->uploadMaxKb(),
            'showProductionWarning' => (bool) config('loglens.production_warning', true)
                && app()->environment('production')
                && !LogLens::isProtected(),

            'ui' => $ui,
            'view' => $view,
            'groups' => $result['groups'] ?? [],
            'groupCount' => (int) ($result['group_count'] ?? 0),
            'otherGroups' => (int) ($result['other_groups'] ?? 0),
            'timeline' => $result['timeline'] ?? null,
            'searchError' => $result['error'] ?? null,
            'canDelete' => $this->canDelete(),
            'fileSize' => is_file($currentFile) ? (int) filesize($currentFile) : 0,
            'liveInterval' => ($view === 'entries' && $currentPage === 1) ? $liveInterval : 0,
            'groupLabel' => $filters['group'] !== '' && isset($result['entries'][0])
                ? $result['entries'][0]['text'] : null,

            'fileId' => $fileId,
            'fileGroups' => $files->grouped(),
            'currentFolder' => $current !== null
                ? ltrim((count($files->roots()) > 1 ? $current['root'] : '') . ' / ' . $current['folder'], ' /')
                : '',
            'format' => $this->parser->formatFor($currentFile),
            'perPage' => $perPage,
            'perPageOptions' => $this->perPageOptions(),
            'defaultPerPage' => $this->maxEntries,

            // Added in 1.4. False while a big file is still being counted.
            'ready' => $ready,
            'statsReady' => $statsReady,
            'listKey' => substr(md5(implode(',', array_column($result['entries'], 'offset')) . '|' . $currentPage), 0, 12),
        ]);
    }

    /**
     * @return int[]
     */
    private function perPageOptions(): array
    {
        $options = array_unique(array_merge(self::PER_PAGE, [$this->maxEntries]));
        sort($options);

        return $options;
    }

    /**
     * Entries on each page: ?per_page= when it is one of the choices, otherwise the max_entries setting.
     */
    private function perPage(Request $request): int
    {
        $asked = (int) $request->query('per_page', 0);

        return in_array($asked, $this->perPageOptions(), true) ? $asked : $this->maxEntries;
    }

    /**
     * One full entry as JSON, used by the detail panel. "html" holds the panel body.
     */
    public function entry(Request $request)
    {
        $file = $this->resolveFile($request->query('file'));
        $offset = Filters::text($request, 'offset');

        $entry = ($file !== null && ctype_digit($offset))
            ? $this->parser->entryAt($file, (int) $offset)
            : null;

        if ($entry === null) {
            return Json::response(['message' => __('loglens::messages.entry_missing')], 404);
        }

        $entry['relative'] = $this->relativeTime($entry['timestamp']);

        return Json::response([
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
        $found = $this->files()->find($request->query('file'));
        $after = Filters::text($request, 'after');

        if ($found === null || !ctype_digit($after)) {
            return Json::response(['message' => __('loglens::messages.file_missing')], 404);
        }

        $filters = Filters::fromRequest($request);
        $result = $this->parser->tail($found['path'], (int) $after, $filters);

        $ui = new ViewState([
            'file' => $found['id'],
            'level' => $filters['level'],
            'search' => $filters['search'],
            'regex' => $filters['regex'],
            'from' => $filters['from'],
            'to' => $filters['to'],
            'group' => $filters['group'],
            'hide' => $filters['hide'],
        ]);

        return Json::response([
            'count' => $result['count'],
            'size' => $result['size'],
            'reset' => $result['reset'],
            'skipped' => $result['skipped'],
            'html' => $result['entries'] === [] ? '' : view('loglens::partials.rows', [
                'logEntries' => $result['entries'],
                'ui' => $ui,
            ])->render(),
        ]);
    }

    public function clear(Request $request, $file = null)
    {
        abort_unless((bool) config('loglens.allow_clear', true), 403, __('loglens::messages.clear_off'));

        $found = $this->files()->find($file ?? $request->query('file', 'laravel.log'));

        if ($found !== null) {
            if (@file_put_contents($found['path'], '') === false) {
                return redirect()->to(LogFiles::route('loglens.index', $found['id']))
                    ->with('error', __('loglens::messages.not_changed', ['name' => $found['name']]));
            }
            $this->parser->forget($found['path']);

            return redirect()->to(LogFiles::route('loglens.index', $found['id']))
                ->with('success', __('loglens::messages.cleared'));
        }

        return redirect()->route('loglens.index')->with('error', __('loglens::messages.not_found'));
    }

    public function delete(Request $request, $file = null)
    {
        abort_unless($this->canDelete(), 403, __('loglens::messages.delete_off'));

        $found = $this->files()->find($file ?? $request->query('file'));

        if ($found !== null) {
            $this->parser->forget($found['path']);
            if (File::delete($found['path'])) {
                return redirect()->route('loglens.index')
                    ->with('success', __('loglens::messages.deleted', ['name' => $found['name']]));
            }

            return redirect()->to(LogFiles::route('loglens.index', $found['id']))
                ->with('error', __('loglens::messages.not_changed', ['name' => $found['name']]));
        }

        return redirect()->route('loglens.index')->with('error', __('loglens::messages.not_found'));
    }

    public function download(Request $request, $file = null)
    {
        $found = $this->files()->find($file ?? $request->query('file', 'laravel.log'));

        if ($found === null) {
            return redirect()->route('loglens.index')->with('error', __('loglens::messages.not_found'));
        }

        $filters = Filters::fromRequest($request);
        if (!Filters::active($filters)) {
            return response()->download($found['path'], $found['name']);
        }

        // Only the entries that match the filters on screen.
        $name = preg_replace('/\.(log|txt)(\.\d+)?$/i', '', $found['name']) . '-filtered.log';
        $path = $found['path'];

        return response()->streamDownload(function () use ($path, $filters) {
            foreach ($this->parser->matching($path, $filters) as $entry) {
                echo $this->parser->toText($entry);
            }
        }, $name, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function upload(Request $request)
    {
        abort_unless((bool) config('loglens.allow_upload', true), 403, __('loglens::messages.upload_off'));

        $request->validate([
            'logFile' => 'required|file|max:' . (int) config('loglens.upload_max_kb', 10240),
        ]);

        $file = $request->file('logFile');
        $extension = strtolower((string) $file->getClientOriginalExtension());

        if (!in_array($extension, ['log', 'txt'], true)) {
            throw ValidationException::withMessages(['logFile' => __('loglens::messages.upload_type')]);
        }

        // The name says it is a log. Look inside too: text files have no zero bytes. Guessing the type from
        // the text, as the "mimes" rule does, refuses real logs such as JSON ones.
        if (str_contains((string) file_get_contents($file->getPathname(), false, null, 0, 65536), "\0")) {
            throw ValidationException::withMessages(['logFile' => __('loglens::messages.upload_not_text')]);
        }

        $name = pathinfo((string) $file->getClientOriginalName(), PATHINFO_FILENAME);
        // No dots, so a name like "page.php.log" can't be taken for a program by a web server.
        $safeName = preg_replace('/[^A-Za-z0-9_-]/', '_', $name) ?: 'loglens';
        $filename = $safeName . '-' . now()->format('YmdHis') . '.' . $extension;

        $folder = $this->files()->uploadPath();
        File::ensureDirectoryExists($folder);
        $file->move($folder, $filename);

        $message = __('loglens::messages.uploaded', ['name' => $filename]);

        if (!$request->expectsJson()) {
            return redirect()->route('loglens.index', ['file' => $filename])->with('success', $message);
        }

        return Json::response([
            'success' => true,
            'filename' => $filename,
            'message' => $message,
        ]);
    }

    /**
     * The largest upload that works: the setting, or PHP's own limit when that is lower.
     */
    private function uploadMaxKb(): int
    {
        $setting = (int) config('loglens.upload_max_kb', 10240);
        $php = (int) floor(UploadedFile::getMaxFilesize() / 1024);

        return $php > 0 ? min($setting, $php) : $setting;
    }

    private function canDelete(): bool
    {
        return LogLens::canDelete();
    }

    /**
     * A fresh file list for each request, so files added or removed since the last request show up.
     */
    private function files(): LogFiles
    {
        return app(LogFiles::class);
    }

    /**
     * Turn a file id from the request into a full path, but only for files Log Lens lists.
     */
    private function resolveFile($id): ?string
    {
        return $this->files()->find($id)['path'] ?? null;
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
        if ($timestamp === '') {
            return '';
        }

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
