<?php

namespace App\Services;

use App\Models\MarketingContact;
use App\Models\MarketingSuppression;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MarketingCustomerImporter
{
    /**
     * @return array{created: int, skipped: int}
     */
    public function importSubscribedCustomers(bool $consentConfirmed): array
    {
        if (! $consentConfirmed) {
            throw ValidationException::withMessages([
                'consent_confirmed' => 'Confirm that the customers have permission to receive marketing emails.',
            ]);
        }

        $created = 0;
        $skipped = 0;
        $seenEmails = [];

        User::query()
            ->where('user_role', 'customer')
            ->whereNotNull('email')
            ->orderBy('id')
            ->chunkById(500, function ($customers) use (&$created, &$skipped, &$seenEmails): void {
                $rows = [];
                foreach ($customers as $customer) {
                    $email = Str::lower(trim((string) $customer->email));
                    if (! filter_var($email, FILTER_VALIDATE_EMAIL) || isset($seenEmails[$email])) {
                        $skipped++;

                        continue;
                    }

                    $seenEmails[$email] = true;
                    $rows[$email] = $customer;
                }

                if ($rows === []) {
                    return;
                }

                $emails = array_keys($rows);
                $suppressedEmails = MarketingSuppression::query()
                    ->whereIn('email', $emails)
                    ->pluck('email')
                    ->all();
                $existingContacts = MarketingContact::query()
                    ->whereIn('email', $emails)
                    ->get()
                    ->keyBy('email');

                foreach ($rows as $email => $customer) {
                    if (in_array($email, $suppressedEmails, true)) {
                        $skipped++;

                        continue;
                    }

                    $name = trim((string) $customer->name);
                    $nameParts = preg_split('/\s+/', $name, 2) ?: [];
                    if ($existingContacts->has($email)) {
                        $existingContact = $existingContacts->get($email);
                        if (blank($existingContact->first_name) && filled($nameParts[0] ?? null)) {
                            $existingContact->first_name = $nameParts[0];
                            $existingContact->last_name ??= $nameParts[1] ?? null;
                            $existingContact->save();
                        }
                        $skipped++;

                        continue;
                    }

                    MarketingContact::query()->create([
                        'email' => $email,
                        'name' => $name,
                        'first_name' => $nameParts[0] ?? null,
                        'last_name' => $nameParts[1] ?? null,
                        'company' => $customer->company,
                        'tags' => ['customer'],
                        'subscription_status' => 'subscribed',
                        'consented_at' => now(),
                        'consent_source' => 'existing_customer_import',
                        'unsubscribe_token' => Str::random(64),
                    ]);
                    $created++;
                }
            });

        return ['created' => $created, 'skipped' => $skipped];
    }
}
