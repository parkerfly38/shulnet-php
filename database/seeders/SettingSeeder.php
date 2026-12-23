<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $settings = [
            // General Settings
            [
                'key' => 'site_name',
                'value' => config('app.name'),
                'group' => 'general',
                'type' => 'text',
                'description' => 'Synagogue name (shown on letters, invoices, emails and printouts)',
            ],
            [
                'key' => 'site_timezone',
                'value' => 'America/New_York',
                'group' => 'general',
                'type' => 'select',
                'description' => 'Timezone for the portal',
            ],
            [
                'key' => 'currency',
                'value' => 'USD',
                'group' => 'general',
                'type' => 'select',
                'description' => 'Default currency for invoicing and financial displays',
            ],

            // Jewish Calendar Settings
            [
                'key' => 'jewish_calendar_location',
                'value' => 'diaspora',
                'group' => 'jewish_calendar',
                'type' => 'select',
                'description' => 'Diaspora or Israel - affects holiday observances',
            ],
            [
                'key' => 'torah_reading_cycle',
                'value' => 'annual',
                'group' => 'jewish_calendar',
                'type' => 'select',
                'description' => 'Annual (Full Torah) or Triennial cycle for Torah readings',
            ],
            [
                'key' => 'shabbat_candle_lighting_offset',
                'value' => '18',
                'group' => 'jewish_calendar',
                'type' => 'text',
                'description' => 'Minutes before sunset for candle lighting',
            ],
            [
                'key' => 'havdalah_offset',
                'value' => '42',
                'group' => 'jewish_calendar',
                'type' => 'text',
                'description' => 'Minutes after sunset for Havdalah',
            ],
            [
                'key' => 'site_latitude',
                'value' => '',
                'group' => 'jewish_calendar',
                'type' => 'text',
                'description' => 'Latitude of the synagogue in decimal degrees, for zmanim',
            ],
            [
                'key' => 'site_longitude',
                'value' => '',
                'group' => 'jewish_calendar',
                'type' => 'text',
                'description' => 'Longitude of the synagogue in decimal degrees (negative in the Americas), for zmanim',
            ],

            // Email Settings
            [
                'key' => 'mail_from_address',
                'value' => 'noreply@example.com',
                'group' => 'email',
                'type' => 'email',
                'description' => 'From email address',
            ],
            [
                'key' => 'mail_from_name',
                'value' => 'Shulnet Portal',
                'group' => 'email',
                'type' => 'text',
                'description' => 'From name for emails',
            ],
            [
                'key' => 'smtp_host',
                'value' => 'smtp.mailtrap.io',
                'group' => 'email',
                'type' => 'text',
                'description' => 'SMTP server host',
            ],
            [
                'key' => 'smtp_port',
                'value' => '2525',
                'group' => 'email',
                'type' => 'text',
                'description' => 'SMTP server port',
            ],
            [
                'key' => 'smtp_username',
                'value' => '',
                'group' => 'email',
                'type' => 'text',
                'description' => 'SMTP username',
            ],
            [
                'key' => 'smtp_password',
                'value' => '',
                'group' => 'email',
                'type' => 'password',
                'description' => 'SMTP password',
            ],
            [
                'key' => 'smtp_encryption',
                'value' => 'tls',
                'group' => 'email',
                'type' => 'select',
                'description' => 'SMTP encryption (tls/ssl)',
            ],

            // Template Settings
            [
                'key' => 'email_header_color',
                'value' => '#1e40af',
                'group' => 'templates',
                'type' => 'color',
                'description' => 'Primary color for email templates',
            ],
            [
                'key' => 'email_footer_text',
                'value' => 'Thank you for being part of our community.',
                'group' => 'templates',
                'type' => 'textarea',
                'description' => 'Default footer text for emails',
            ],
            [
                'key' => 'pdf_header_logo_url',
                'value' => '',
                'group' => 'templates',
                'type' => 'text',
                'description' => 'URL to logo for PDF templates',
            ],
            [
                'key' => 'pdf_footer_text',
                'value' => '',
                'group' => 'templates',
                'type' => 'textarea',
                'description' => 'Default footer text for PDF documents',
            ],

            // Content Management Settings
            [
                'key' => 'asset_storage_provider',
                'value' => 'local',
                'group' => 'content',
                'type' => 'select',
                'description' => 'Storage provider for HTML page assets (local, cloudflare, s3, azure)',
            ],
            [
                'key' => 'html_publish_destination',
                'value' => 'local',
                'group' => 'content',
                'type' => 'select',
                'description' => 'Where to publish HTML pages (local, s3, azure, zip)',
            ],
            [
                'key' => 'html_publish_s3_bucket',
                'value' => '',
                'group' => 'content',
                'type' => 'text',
                'description' => 'S3 bucket name for HTML publishing',
            ],
            [
                'key' => 'html_publish_s3_path',
                'value' => '',
                'group' => 'content',
                'type' => 'text',
                'description' => 'S3 path prefix for HTML files (optional)',
            ],
            [
                'key' => 'html_publish_azure_container',
                'value' => '',
                'group' => 'content',
                'type' => 'text',
                'description' => 'Azure Storage container name for HTML publishing',
            ],
            [
                'key' => 'html_publish_azure_path',
                'value' => '',
                'group' => 'content',
                'type' => 'text',
                'description' => 'Azure Storage path prefix for HTML files (optional)',
            ],
            [
                'key' => 'website_home_page',
                'value' => '',
                'group' => 'content',
                'type' => 'select',
                'description' => 'Published page shown at the website home address (blank keeps the welcome screen)',
            ],
            [
                'key' => 'website_path_prefix',
                'value' => '',
                'group' => 'content',
                'type' => 'text',
                'description' => 'Optional folder for public pages, e.g. "site" serves /site/about (blank serves /about)',
            ],
        ];

        foreach ($settings as $setting) {
            Setting::updateOrCreate(
                ['key' => $setting['key']],
                $setting
            );
        }

        $this->command->info('Settings seeded successfully!');
    }
}
