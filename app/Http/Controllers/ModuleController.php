<?php

namespace App\Http\Controllers;

use App\Enums\Module;
use App\Services\Modules\ModulePolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Where admins choose which modules the menus show. */
class ModuleController extends Controller
{
    public function edit(): Response
    {
        $disabled = ModulePolicy::disabled();

        return Inertia::render('settings/modules', [
            'modules' => array_map(fn (Module $module) => [
                'key' => $module->value,
                'label' => $module->label(),
                'description' => $module->description(),
                'group' => $module->group(),
                'enabled' => ! in_array($module->value, $disabled, true),
            ], Module::cases()),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'enabled' => 'present|array',
            'enabled.*' => ['required', Rule::enum(Module::class)],
        ]);

        ModulePolicy::save($validated['enabled']);

        return back()->with('success', __('Modules saved.'));
    }
}
