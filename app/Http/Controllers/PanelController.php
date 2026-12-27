<?php

namespace App\Http\Controllers;

use App\Services\Panels\PanelAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Landing after login: one panel opens by itself, several are offered to choose from. */
class PanelController extends Controller
{
    public function __construct(private readonly PanelAccess $panels) {}

    public function home(Request $request): RedirectResponse|Response
    {
        $current = $this->panels->current($request->user());

        return $current ? redirect()->to($this->panels->homeUrl($current)) : $this->index($request);
    }

    public function index(Request $request): RedirectResponse|Response
    {
        $panels = $this->panels->for($request->user());

        if (count($panels) === 1) {
            $slug = array_key_first($panels);
            $this->panels->enter($slug);

            return redirect()->to($this->panels->homeUrl($slug));
        }

        return response()->view('panels.index', [
            'panels'  => $panels,
            'current' => $this->panels->current($request->user()),
        ], $panels ? 200 : 403);
    }

    public function enter(Request $request, string $panel): RedirectResponse
    {
        abort_unless(array_key_exists($panel, $this->panels->for($request->user())), 403, 'This panel is not assigned to you.');

        $this->panels->enter($panel);

        // The page that sent the user here to choose, when it belongs to the chosen panel.
        $intended = (string) $request->session()->pull('url.intended');
        $area = url(config("panels.{$panel}.area"));

        return redirect()->to(str_starts_with($intended, $area . '/') ? $intended : $this->panels->homeUrl($panel));
    }
}
