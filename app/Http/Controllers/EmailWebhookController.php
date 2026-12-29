<?php

namespace App\Http\Controllers;

use App\Services\EmailDelivery\DeliverySettings;
use App\Services\EmailDelivery\ReportRecorder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** What the mail provider tells us about emails we sent. */
class EmailWebhookController extends Controller
{
    public function __invoke(Request $request, string $provider, ReportRecorder $recorder): Response
    {
        $reports = app(DeliverySettings::PROVIDERS[$provider][0]);
        abort_unless($reports->signed($request), 403);

        foreach ($reports->read($request) as $report) {
            $recorder->record($report);
        }

        return response()->noContent();
    }
}
