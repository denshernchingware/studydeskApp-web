<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireYoutubeOwner
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->user()) return redirect('/admin/login');
        abort_if($request->user()->isBlocked(), 403);
        return $next($request);
    }
}
