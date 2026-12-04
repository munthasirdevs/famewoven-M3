<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\PortalSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PortalSessionController extends Controller
{
    public function __invoke(Request $request, PortalSession $sessions): JsonResponse
    {
        $user = $request->user() ?? $sessions->restore($request);
        $portal = $sessions->portal($request);
        $state = null;

        if ($user && $sessions->hasCurrentAccess($request, $user)) {
            $state = $sessions->state($request, $user, $request->isMethod('POST'));
        }

        if ($state === null && ($user || $request->session()->has('portal_session'))) {
            $sessions->end($request);
        }

        return response()->json($state ?? ['sign_in' => route($portal->routeName('login'))], $state === null ? 401 : 200)
            ->header('Cache-Control', 'no-store, private');
    }
}
