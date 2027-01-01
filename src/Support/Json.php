<?php

namespace Laxmidhar\LogLens\Support;

use Illuminate\Http\JsonResponse;

class Json
{
    /**
     * A JSON answer that also works when the log holds broken bytes, which JSON does not allow. They
     * show up as a replacement sign, the same as on the page.
     *
     * @param array<string, mixed> $data
     */
    public static function response(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status, [], JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
