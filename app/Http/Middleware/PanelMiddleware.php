<?php

namespace App\Http\Middleware;

use App\Services\Panels\PanelAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Lets a user into an area (config panels.*.area) only through a panel assigned to them. */
class PanelMiddleware
{
    public function __construct(private readonly PanelAccess $panels) {}

    /**
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, string $area): Response
    {
        $user = $request->user();
        $allowed = $this->panels->for($user, $area);
        $isPage = $request->isMethod('GET') && ! $request->expectsJson();

        if (! $allowed) {
            // Someone from another panel who opened a link of this one goes to their own place.
            if ($isPage && $this->panels->for($user)) {
                return redirect()->route('dashboard');
            }
            abort(403, "Access Denied: You do not have the {$area} panel permissions.");
        }

        if (! $this->panels->current($user, $area)) {
            if (count($allowed) > 1 && $isPage) {
                $request->session()->put('url.intended', $request->fullUrl());

                return redirect()->route('panels.index');
            }
            $this->panels->enter(array_key_first($allowed));
        }

        return $next($request);
    }
}
