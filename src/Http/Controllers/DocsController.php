<?php

declare(strict_types=1);

namespace Digitalku\Modules\Api\Http\Controllers;

use Digitalku\Modules\Api\Docs\OpenApi;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

class DocsController
{
    public function page(OpenApi $openApi): View
    {
        return view('api::docs', ['operations' => $openApi->operations(), 'openApi' => $openApi]);
    }

    public function json(OpenApi $openApi): JsonResponse
    {
        return response()->json($openApi->document(), 200, [
            'Content-Disposition' => 'inline; filename="openapi.json"',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
}
