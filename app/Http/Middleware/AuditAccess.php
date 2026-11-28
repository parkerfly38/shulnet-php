<?php

namespace App\Http\Middleware;

use App\Services\AuditLogger;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Records successful access to sensitive data in the audit log.
 * Usage: ->middleware('audit:exported,Members export') or 'audit:viewed,Student record'.
 */
class AuditAccess
{
    /** Request fields never copied into the log. */
    private const SKIP_INPUT = ['_token', '_method', 'password', 'password_confirmation', 'current_password'];

    public function __construct(private AuditLogger $audit) {}

    public function handle(Request $request, Closure $next, string $event = 'viewed', ?string $label = null): Response
    {
        $response = $next($request);

        if ($response->getStatusCode() < 400) {
            $route = $request->route();
            $parameters = $route?->parameters() ?? [];
            $subject = Arr::first($parameters, fn ($value) => $value instanceof Model);

            $this->audit->access($event, $label ?? Str::headline((string) $route?->getName()), $subject, array_filter([
                'route' => $route?->getName(),
                'parameters' => array_map(fn ($value) => $value instanceof Model ? $value->getKey() : $value, $parameters) ?: null,
                'filters' => Arr::except($request->input(), self::SKIP_INPUT) ?: null,
            ]));
        }

        return $response;
    }
}
