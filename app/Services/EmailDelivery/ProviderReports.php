<?php

namespace App\Services\EmailDelivery;

use Illuminate\Http\Request;

/** Reads one mail provider's webhook. */
interface ProviderReports
{
    /** Whether the provider sent this. False when no key is set. */
    public function signed(Request $request): bool;

    /** @return list<DeliveryReport> without the events we have no use for */
    public function read(Request $request): array;
}
