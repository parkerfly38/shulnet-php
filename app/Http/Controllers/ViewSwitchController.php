<?php

namespace App\Http\Controllers;

use App\Enums\DashboardView;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;

class ViewSwitchController extends Controller
{
    /**
     * Switch between the admin and member views.
     */
    public function switch(Request $request)
    {
        $request->validate([
            'view' => 'required|string|in:'.implode(',', DashboardView::values()),
        ]);

        $user = $request->user();

        if (! $user->canSwitchViews()) {
            return response()->json([
                'message' => 'You do not have more than one view to switch between.',
            ], 403);
        }

        $view = DashboardView::from($request->input('view'));
        Session::put('active_view', $view->value);

        if ($view === DashboardView::Admin) {
            return redirect()->route($user->staffHomeRoute());
        }

        return $user->member
            ? redirect()->route('member.dashboard')
            : redirect()->route('dashboard');
    }

    /**
     * The views the user can switch between.
     */
    public function availableViews(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'enabled' => $user->canSwitchViews(),
            'views' => $user->canSwitchViews()
                ? array_map(fn ($view) => ['value' => $view->value, 'label' => $view->label()], DashboardView::cases())
                : [],
            'active_view' => $user->getActiveView()->value,
        ]);
    }
}
