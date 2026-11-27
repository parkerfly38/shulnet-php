<div style="margin: 16px auto; max-width: 32em;">
    <label for="envelope-size">Envelope size</label>
    <select id="envelope-size">
        <option value="number10">#10 (9.5 × 4.125 in)</option>
        <option value="dl">DL (220 × 110 mm)</option>
        <option value="c5">C5 (229 × 162 mm)</option>
    </select>
    <p><label for="return-address">Return address (add the mailing address below the synagogue name)</label></p>
    <textarea id="return-address" rows="4" style="width: 100%; box-sizing: border-box;">{{ $organizationName }}</textarea>
    @php
        $missingAddresses = $envelopeRecipients->filter(fn ($member) => ! trim((string) $member->address_line_1) || ! trim((string) $member->city));
    @endphp
    @if ($missingAddresses->isNotEmpty())
        <p>Check missing street or city for:
            {{ $missingAddresses->map(fn ($member) => trim($member->first_name.' '.$member->last_name))->implode(', ') }}.
        </p>
    @endif
    <p>Choose the matching paper size in your printer settings, print at actual size, and check the printer's envelope orientation.</p>
    <button type="button" id="print-envelopes" @disabled($envelopeRecipients->isEmpty())>Print Envelopes ({{ $envelopeRecipients->count() }})</button>
</div>
