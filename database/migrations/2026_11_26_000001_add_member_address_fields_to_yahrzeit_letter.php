<?php

use App\Services\YahrzeitLetterService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const ADDRESS_FIELD_NAMES = [
        'member_address_line_1',
        'member_address_line_2',
        'member_city',
        'member_state',
        'member_zip',
        'member_country',
        'member_city_state_zip',
    ];

    private const ADDRESS_MARKUP = <<<'HTML'
    <div class="recipient-address">
        {{#if member_address_line_1}}<p>{{member_address_line_1}}</p>{{/if}}
        {{#if member_address_line_2}}<p>{{member_address_line_2}}</p>{{/if}}
        {{#if member_city_state_zip}}<p>{{member_city_state_zip}}</p>{{/if}}
        {{#if member_country}}<p>{{member_country}}</p>{{/if}}
    </div>

HTML;

    public function up(): void
    {
        $template = DB::table('pdf_templates')->where('slug', YahrzeitLetterService::TEMPLATE_SLUG)->first();

        if (! $template) {
            return;
        }

        $fields = json_decode($template->available_fields ?? '[]', true) ?: [];
        $existingNames = array_column($fields, 'name');
        $addressFields = array_values(array_filter(
            YahrzeitLetterService::availableFields(),
            fn (array $field) => in_array($field['name'], self::ADDRESS_FIELD_NAMES, true)
                && ! in_array($field['name'], $existingNames, true)
        ));

        $html = $template->html_content;
        $salutation = '<p>Dear {{member_full_name}},</p>';
        if (! str_contains($html, 'class="recipient-address"') && str_contains($html, $salutation)) {
            $html = str_replace($salutation, self::ADDRESS_MARKUP.$salutation, $html);
        }

        DB::table('pdf_templates')->where('id', $template->id)->update([
            'available_fields' => json_encode(array_merge($fields, $addressFields)),
            'html_content' => $html,
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $template = DB::table('pdf_templates')->where('slug', YahrzeitLetterService::TEMPLATE_SLUG)->first();

        if (! $template) {
            return;
        }

        $fields = json_decode($template->available_fields ?? '[]', true) ?: [];
        $fields = array_values(array_filter(
            $fields,
            fn (array $field) => ! in_array($field['name'] ?? null, self::ADDRESS_FIELD_NAMES, true)
        ));

        DB::table('pdf_templates')->where('id', $template->id)->update([
            'available_fields' => json_encode($fields),
            'html_content' => str_replace(self::ADDRESS_MARKUP, '', $template->html_content),
            'updated_at' => now(),
        ]);
    }
};
