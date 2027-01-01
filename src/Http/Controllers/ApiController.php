<?php

namespace Laxmidhar\LogLens\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Laxmidhar\LogLens\Services\LogFiles;
use Laxmidhar\LogLens\Services\LogParser;
use Laxmidhar\LogLens\Support\Filters;
use Laxmidhar\LogLens\Support\Json;

/**
 * Read-only JSON API. Same access checks as the page.
 *
 *   GET {prefix}/api/files
 *   GET {prefix}/api/entries?file=&page=&per_page=&level=&search=&regex=&from=&to=&group=&hide=
 *   GET {prefix}/api/entries/{offset}?file=
 *   GET {prefix}/api/groups?file=&level=&search=...
 *   GET {prefix}/api/stats?file=&level=&search=...
 */
class ApiController extends Controller
{
    public function __construct(private LogParser $parser)
    {
    }

    public function files(): JsonResponse
    {
        $data = array_map(fn (array $file) => [
            'id' => $file['id'],
            'name' => $file['name'],
            'folder' => $file['folder'],
            'root' => $file['root'],
            'size' => $file['size'],
            'modified' => date(DATE_ATOM, $file['modified']),
            'format' => $this->parser->formatFor($file['path'])->name(),
        ], $this->logFiles()->all());

        return Json::response(['data' => $data]);
    }

    public function entries(Request $request): JsonResponse
    {
        $file = $this->fileFrom($request);
        if ($file === null) {
            return $this->missing();
        }

        $perPage = min(1000, max(1, (int) $request->query('per_page', config('loglens.max_entries', 500))));
        $filters = Filters::fromRequest($request);
        $result = $this->parser->parse($file['path'], $filters, max(1, (int) $request->query('page', 1)), $perPage);

        return Json::response([
            'data' => array_map(fn ($entry) => $this->clean($entry), $result['entries']),
            'meta' => [
                'file' => $file['id'],
                'format' => $this->parser->formatFor($file['path'])->name(),
                'page' => $result['current_page'],
                'per_page' => $perPage,
                'total' => $result['total'],
                'total_pages' => $result['total_pages'],
                'filters' => $filters,
                'search_error' => $result['error'] ?? null,
            ],
        ]);
    }

    public function entry(Request $request, string $offset): JsonResponse
    {
        $file = $this->fileFrom($request);
        $entry = $file !== null && ctype_digit($offset) ? $this->parser->entryAt($file['path'], (int) $offset) : null;

        if ($entry === null) {
            return Json::response(['message' => __('loglens::messages.entry_missing')], 404);
        }

        return Json::response(['data' => $this->clean($entry)]);
    }

    public function groups(Request $request): JsonResponse
    {
        $file = $this->fileFrom($request);
        if ($file === null) {
            return $this->missing();
        }

        $filters = Filters::fromRequest($request);
        $result = $this->parser->parse($file['path'], $filters + ['groups' => true], 1, 1);

        return Json::response([
            'data' => array_map(fn ($group) => [
                'hash' => $group['hash'],
                'level' => $group['level'],
                'message' => $group['message'],
                'count' => $group['count'],
                'first' => $group['first'],
                'last' => $group['last'],
                'last_offset' => $group['last_offset'],
            ], $result['groups']),
            'meta' => [
                'file' => $file['id'],
                'total' => $result['total'],
                'group_count' => $result['group_count'],
                'not_grouped' => $result['other_groups'],
            ],
        ]);
    }

    public function stats(Request $request): JsonResponse
    {
        $file = $this->fileFrom($request);
        if ($file === null) {
            return $this->missing();
        }

        $filters = Filters::fromRequest($request);
        $result = $this->parser->parse($file['path'], $filters, 1, 1);

        return Json::response([
            'data' => [
                'levels' => $result['stats'],
                'total' => array_sum($result['stats']),
                'matching' => $result['total'],
                'timeline' => $result['timeline'],
            ],
            'meta' => ['file' => $file['id']],
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fileFrom(Request $request): ?array
    {
        $files = $this->logFiles();
        $id = $request->query('file');

        return $id === null || $id === '' ? ($files->all()[0] ?? null) : $files->find($id);
    }

    private function logFiles(): LogFiles
    {
        return app(LogFiles::class);
    }

    private function missing(): JsonResponse
    {
        return Json::response(['message' => __('loglens::messages.file_missing')], 404);
    }

    /**
     * @param array<string, mixed> $entry
     * @return array<string, mixed>
     */
    private function clean(array $entry): array
    {
        unset($entry['raw'], $entry['context_json']);
        $entry['level'] = strtolower((string) $entry['level']);

        return $entry;
    }
}
