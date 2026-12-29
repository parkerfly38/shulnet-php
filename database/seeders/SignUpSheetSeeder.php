<?php

namespace Database\Seeders;

use App\Models\Form;
use App\Models\Note;
use App\Services\SignUps\SheetEditor;
use App\Services\SignUps\SlotClaims;
use Carbon\CarbonInterface;
use Database\Seeders\Concerns\SeedsDemoData;
use Illuminate\Database\Seeder;

/** Two sign-up sheets partly filled: paid kiddush sponsorships, and a meal train tied to a care alert. */
class SignUpSheetSeeder extends Seeder
{
    use SeedsDemoData;

    public function run(SheetEditor $editor, SlotClaims $claims): void
    {
        if (Form::signUpSheets()->exists()) {
            return;
        }

        $members = $this->demoMembers(6);
        $shabbat = SlotClaims::today()->next(CarbonInterface::SATURDAY);
        $evening = SlotClaims::today()->addDays(3);

        $kiddush = $editor->save(new Form, [
            'name' => 'Kiddush Sponsorship',
            'description' => 'Sponsor a Shabbat kiddush in honor or memory of someone.',
            'schema' => [['id' => 'occasion', 'type' => 'text', 'label' => 'In honor or memory of', 'required' => false]],
            'is_active' => true,
            'is_sign_up' => true,
            'gl_account_id' => $this->account('4200')->id,
            'slots' => array_map(fn (int $week) => [
                'label' => 'Kiddush sponsor',
                'date' => $shabbat->addWeeks($week)->toDateString(),
                'price' => 180,
            ], range(0, 7)),
        ]);
        $slots = $kiddush->slots()->pluck('id');
        $claims->take($kiddush, $members[0], [$slots[1]], ['occasion' => 'Rachel\'s birthday']);
        $invoice = $claims->take($kiddush, $members[2], [$slots[2], $slots[5]], ['occasion' => 'In memory of our parents']);
        $this->pay($invoice, 'check', now(), 'DEMO-KIDDUSH-CHECK');

        $meals = $editor->save(new Form, [
            'name' => 'Meals for a Family Recovering from Surgery',
            'description' => 'Please bring a kosher dinner for three. Leave it with the office by 5:30 PM.',
            'schema' => [['id' => 'menu', 'type' => 'textarea', 'label' => 'What will you bring?', 'required' => true]],
            'is_active' => true,
            'is_sign_up' => true,
            'reminder_days' => 1,
            // Seeded by DemoExperienceSeeder
            'note_id' => Note::whereNotNull('member_care_alert')->where('name', 'Casey in hospital after surgery')->value('id'),
            'slots' => array_map(fn (int $day) => [
                'label' => 'Dinner',
                'date' => $evening->addDays($day)->toDateString(),
                'start_time' => '17:30',
            ], range(0, 6)),
        ]);
        $slots = $meals->slots()->pluck('id');
        $claims->take($meals, $members[3], [$slots[0]], ['menu' => 'Vegetable lasagna and salad']);
        $claims->take($meals, $members[4], [$slots[1], $slots[4]], ['menu' => 'Chicken soup with matzah balls']);
    }
}
