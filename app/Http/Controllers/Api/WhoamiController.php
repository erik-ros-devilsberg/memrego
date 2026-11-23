<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\WhoamiResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WhoamiController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        return (new WhoamiResource($this->actor($request)))->response();
    }
}
