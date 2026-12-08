<?php

namespace App\Filament\Marketing\Pages;

use App\Models\MarketingCampaign;
use App\Models\MarketingChannel;
use App\Models\MarketingContact;
use App\Models\MarketingSegment;
use App\Models\MarketingSuppression;
use App\Models\MarketingTemplate;
use App\Filament\Marketing\Resources\MarketingCampaignResource;
use App\Services\MarketingAccess;
use App\Services\MarketingCampaignSender;
use App\Services\MarketingHtmlSanitizer;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SendCampaign extends Page
{
    protected static ?string $slug = 'send-campaign';

    protected static ?string $navigationGroup = 'Email Marketing';

    protected static ?string $navigationLabel = 'Create campaign';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationIcon = 'heroicon-o-paper-airplane';

    protected static ?int $navigationSort = 55;

    protected static string $view = 'filament.marketing.pages.send-campaign';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return MarketingAccess::allows(auth()->user());
    }

    public function mount(): void
    {
        $channel = MarketingChannel::query()->where('is_active', true)->first();
        $this->form->fill([
            'audience_type' => 'segment',
            'from_name' => $channel?->from_name,
            'from_address' => $channel?->from_address,
            'reply_to' => $channel?->reply_to,
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('1. Choose your audience')
                    ->description('Use a saved segment, select subscribed contacts, or enter opted-in email addresses directly. Opted-out and suppressed addresses are excluded.')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('Campaign name')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\Select::make('audience_type')
                            ->label('Choose recipients by')
                            ->options(['segment' => 'Saved audience segment', 'contacts' => 'Select contacts', 'emails' => 'Email addresses'])
                            ->default('segment')
                            ->live()
                            ->required(),
                        Forms\Components\Select::make('segment_id')
                            ->label('Audience segment')
                            ->options(fn (): array => MarketingSegment::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->required(fn (Forms\Get $get): bool => $get('audience_type') === 'segment')
                            ->visible(fn (Forms\Get $get): bool => $get('audience_type') === 'segment')
                            ->live()
                            ->rules([Rule::exists('marketing_segments', 'id')]),
                        Forms\Components\TagsInput::make('to')
                            ->label('To')
                            ->placeholder('Enter an email address and press Enter')
                            ->required(fn (Forms\Get $get): bool => $get('audience_type') === 'emails')
                            ->visible(fn (Forms\Get $get): bool => in_array($get('audience_type'), ['contacts', 'emails'], true))
                            ->rules(['array', 'max:1000'])
                            ->nestedRecursiveRules(['email', 'max:255'])
                            ->helperText('Add extra addresses alongside selected contacts, or leave contacts empty and send to these addresses only. New addresses do not need contact records.'),
                        Forms\Components\Checkbox::make('direct_recipients_confirmed')
                            ->label('I confirm these recipients agreed to receive marketing emails.')
                            ->accepted()
                            ->required(fn (Forms\Get $get): bool => $get('audience_type') === 'emails' || filled($get('to')))
                            ->visible(fn (Forms\Get $get): bool => $get('audience_type') === 'emails' || filled($get('to'))),
                        Forms\Components\Select::make('contact_ids')
                            ->label('Select contacts')
                            ->multiple()
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search): array => $this->searchableContacts($search))
                            ->getOptionLabelsUsing(fn (array $values): array => MarketingContact::query()
                                ->whereIn('id', $values)
                                ->pluck('email', 'id')
                                ->all())
                            ->required(fn (Forms\Get $get): bool => $get('audience_type') === 'contacts' && blank($get('to')))
                            ->visible(fn (Forms\Get $get): bool => $get('audience_type') === 'contacts')
                            ->live(),
                        Forms\Components\Select::make('template_id')
                            ->label('Email template')
                            ->options(fn (): array => MarketingTemplate::query()
                                ->orderBy('name')
                                ->get()
                                ->mapWithKeys(fn (MarketingTemplate $template): array => [
                                    $template->id => "{$template->name} — {$template->subject}",
                                ])
                                ->all())
                            ->searchable()
                            ->required()
                            ->helperText('The subject and email content come from this template.')
                            ->live()
                            ->rules([Rule::exists('marketing_templates', 'id')]),
                        Forms\Components\Actions::make([
                            Forms\Components\Actions\Action::make('previewEmail')
                                ->label('Preview email')
                                ->icon('heroicon-o-eye')
                                ->modalHeading('Campaign email preview')
                                ->modalWidth('7xl')
                                ->modalContent(function (Forms\Get $get) {
                                    $channel = MarketingChannel::query()->where('is_active', true)->first();

                                    return view('filament.marketing.templates.preview', [
                                        'template' => MarketingTemplate::query()->findOrFail($get('template_id')),
                                        'previewContact' => $this->previewContact(
                                            $get('audience_type'),
                                            $get('segment_id'),
                                            $get('contact_ids'),
                                            $get('to'),
                                        ),
                                        'senderName' => $get('from_name') ?: $channel?->from_name,
                                        'senderAddress' => $get('from_address') ?: $channel?->from_address,
                                    ]);
                                })
                                ->modalSubmitAction(false)
                                ->modalCancelActionLabel('Close')
                                ->visible(fn (Forms\Get $get): bool => filled($get('template_id'))),
                        ]),
                        Forms\Components\Placeholder::make('recipient_estimate')
                            ->label('Estimated recipients')
                            ->content(fn (Forms\Get $get): string => number_format($this->estimateRecipients(
                                $get('audience_type'),
                                $get('segment_id'),
                                $get('contact_ids'),
                                $get('to'),
                            ))),
                    ])
                    ->columns(2),
                Forms\Components\Section::make('2. Choose the email and sender')
                    ->description('Select a saved template, preview it, then confirm who the email comes from.')
                    ->schema([
                        Forms\Components\TextInput::make('from_name')->required()->maxLength(255),
                        Forms\Components\TextInput::make('from_address')->email()->required()->maxLength(255),
                        Forms\Components\TextInput::make('reply_to')->email()->maxLength(255),
                        Forms\Components\DateTimePicker::make('scheduled_at')
                            ->label('Send time (leave blank to send now)')
                            ->native(false)
                            ->minDate(now()),
                        Forms\Components\TextInput::make('test_email')
                            ->label('Send test to this email address')
                            ->email()
                            ->maxLength(255)
                            ->helperText('Enter the exact address that should receive the test message.'),
                        Forms\Components\Placeholder::make('smtp_status')
                            ->label('Delivery status')
                            ->content(fn (): string => ($channel = MarketingChannel::query()->where('is_active', true)->first())
                                ? "SMTP is configured. Delivery runs in the background (daily limit: {$channel->daily_limit}). Keep the email-marketing queue worker running; the local composer dev command starts it."
                                : 'No active SMTP channel. Configure one before sending.'),
                    ])
                    ->columns(2),
            ])
            ->statePath('data');
    }

    public function send(): void
    {
        $state = $this->form->getState();
        $campaign = DB::transaction(function () use ($state): MarketingCampaign {
            $template = MarketingTemplate::query()->findOrFail($state['template_id']);
            $emailHtml = app(MarketingHtmlSanitizer::class)->sanitize($template->html_body);
            if (trim(strip_tags($emailHtml)) === '') {
                throw ValidationException::withMessages([
                    'data.template_id' => 'Choose a template with email content before queuing the campaign.',
                ]);
            }

            $segment = $this->resolveAudience($state);
            $directRecipients = $state['audience_type'] === 'emails'
                ? $this->directRecipientsForCampaign($state)
                : null;

            return MarketingCampaign::query()->create([
                'name' => $state['name'],
                'segment_id' => $segment?->id,
                'direct_recipients' => $directRecipients,
                'template_id' => $template->id,
                'created_by' => auth()->id(),
                'subject' => $template->subject,
                'preview_text' => $template->preview_text,
                'html_snapshot' => $emailHtml,
                'signature_html_snapshot' => app(MarketingHtmlSanitizer::class)->sanitize(
                    MarketingChannel::query()->where('is_active', true)->value('email_signature') ?? '',
                ),
                'from_name' => $state['from_name'],
                'from_address' => $state['from_address'],
                'reply_to' => $state['reply_to'] ?? null,
                'scheduled_at' => $state['scheduled_at'] ?? null,
            ]);
        });

        app(MarketingCampaignSender::class)->queue($campaign);

        Notification::make()
            ->title(filled($campaign->scheduled_at) && $campaign->scheduled_at->isFuture()
                ? 'Campaign scheduled'
                : 'Campaign started')
            ->body('Campaign status and recipient activity are available on this campaign page.')
            ->success()
            ->send();

        $this->redirect(MarketingCampaignResource::getUrl('view', ['record' => $campaign]));
    }

    public function sendTest(): void
    {
        $state = $this->form->getState();
        $testEmail = $state['test_email'] ?? null;
        if (! is_string($testEmail) || ! filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages([
                'data.test_email' => 'Enter a valid address for the test email.',
            ]);
        }

        $template = MarketingTemplate::query()->findOrFail($state['template_id']);
        $campaign = new MarketingCampaign([
            'subject' => $template->subject,
            'from_name' => $state['from_name'] ?? null,
            'from_address' => $state['from_address'] ?? null,
            'reply_to' => $state['reply_to'] ?? null,
        ]);
        $campaign->setRelation('template', $template);

        app(MarketingCampaignSender::class)->sendTest($campaign, $testEmail);

        Notification::make()
            ->title('Test email sent')
            ->body("A test message was sent to {$testEmail}.")
            ->success()
            ->send();
    }

    private function resolveAudience(array $state): ?MarketingSegment
    {
        if ($state['audience_type'] === 'segment') {
            return MarketingSegment::query()->findOrFail($state['segment_id']);
        }

        if ($state['audience_type'] === 'emails') {
            return null;
        }

        $contactIds = array_values(array_unique(array_map('intval', $state['contact_ids'] ?? [])));
        if ($contactIds === []) {
            if (blank($state['to'] ?? null)) {
                throw ValidationException::withMessages([
                    'data.contact_ids' => 'Select at least one contact or enter an address in To.',
                ]);
            }

            return null;
        }

        $eligibleCount = MarketingContact::query()
            ->whereIn('id', $contactIds)
            ->where('subscription_status', 'subscribed')
            ->whereNull('unsubscribed_at')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('marketing_suppressions')
                ->whereRaw('LOWER(marketing_suppressions.email) = LOWER(marketing_contacts.email)'))
            ->count();

        if ($eligibleCount !== count($contactIds) || $eligibleCount === 0) {
            throw ValidationException::withMessages([
                'data.contact_ids' => 'Choose at least one subscribed contact. Suppressed and opted-out contacts cannot receive campaigns.',
            ]);
        }

        $segment = MarketingSegment::query()->create([
            'name' => $state['name'].' audience',
            'type' => 'static',
            'rules' => ['match' => 'all', 'conditions' => []],
            'created_by' => auth()->id(),
        ]);
        $segment->staticContacts()->sync($contactIds);

        return $segment;
    }

    private function estimateRecipients(?string $type, mixed $segmentId, mixed $contactIds, mixed $to = null): int
    {
        if ($type === 'contacts') {
            $contactEmails = MarketingContact::query()
                ->whereIn('id', is_array($contactIds) ? $contactIds : [])
                ->where('subscription_status', 'subscribed')
                ->whereNull('unsubscribed_at')
                ->whereNotExists(fn ($query) => $query->selectRaw('1')
                    ->from('marketing_suppressions')
                    ->whereRaw('LOWER(marketing_suppressions.email) = LOWER(marketing_contacts.email)'))
                ->pluck('email')
                ->map(fn (string $email): string => mb_strtolower($email))
                ->all();
            $directEmails = $this->filterEligibleDirectAddresses(
                $this->normalizedDirectAddresses(is_array($to) ? $to : []),
            );

            return count(array_unique([...$contactEmails, ...$directEmails]));
        }

        if ($type === 'emails') {
            $addresses = $this->normalizedDirectAddresses(is_array($to) ? $to : []);

            return count($this->filterEligibleDirectAddresses($addresses));
        }

        return MarketingSegment::query()->find($segmentId)?->contactsQuery()->count() ?? 0;
    }

    /**
     * @return array<string, mixed>
     */
    private function previewContact(?string $type, mixed $segmentId, mixed $contactIds, mixed $to = null): array
    {
        $query = MarketingContact::query()
            ->where('subscription_status', 'subscribed')
            ->whereNull('unsubscribed_at')
            ->whereNotExists(fn ($subquery) => $subquery->selectRaw('1')
                ->from('marketing_suppressions')
                ->whereRaw('LOWER(marketing_suppressions.email) = LOWER(marketing_contacts.email)'));

        $contact = null;
        if ($type === 'emails' || ($type === 'contacts' && (! is_array($contactIds) || $contactIds === []))) {
            $email = $this->filterEligibleDirectAddresses(
                $this->normalizedDirectAddresses(is_array($to) ? $to : []),
            )[0] ?? null;
            if ($email) {
                $contact = $query->whereRaw('LOWER(email) = ?', [$email])->first();
                if (! $contact) {
                    return ['email' => $email, 'name' => '', 'first_name' => '', 'last_name' => '', 'custom' => []];
                }
            }
        }
        if ($type === 'segment' && filled($segmentId)) {
            $segment = MarketingSegment::query()->find($segmentId);
            $contact = $segment?->contactsQuery()->first();
        } elseif ($type === 'contacts' && is_array($contactIds) && $contactIds !== []) {
            $contact = $query->whereIn('id', $contactIds)->orderBy('id')->first();
        }

        if (! $contact) {
            return [
                'name' => 'Morgan Lee',
                'first_name' => 'Morgan',
                'last_name' => 'Lee',
                'email' => 'morgan@example.com',
                'company' => 'Northstar Studio',
                'job_title' => 'Marketing Director',
                'industry' => 'Professional services',
                'location' => 'Doha',
                'custom' => ['company_size' => '50–100'],
            ];
        }

        return [
            'name' => $contact->name,
            'first_name' => $contact->first_name,
            'last_name' => $contact->last_name,
            'email' => $contact->email,
            'company' => $contact->company,
            'job_title' => $contact->job_title,
            'industry' => $contact->industry,
            'location' => $contact->location,
            'custom' => $contact->custom_properties ?? [],
        ];
    }

    /** @return list<string> */
    private function directRecipientsForCampaign(array $state): array
    {
        $rawAddresses = is_array($state['to'] ?? null) ? $state['to'] : [];
        $addresses = $this->normalizedDirectAddresses($rawAddresses);
        $hasInvalidAddress = collect($rawAddresses)->contains(fn (mixed $email): bool =>
            ! filter_var(mb_strtolower(trim((string) $email)), FILTER_VALIDATE_EMAIL));
        if ($state['audience_type'] === 'emails' && $addresses === []) {
            throw ValidationException::withMessages(['data.to' => 'Enter at least one email address.']);
        }
        if ($hasInvalidAddress) {
            throw ValidationException::withMessages(['data.to' => 'Enter at least one valid email address.']);
        }
        if ($addresses === []) {
            return [];
        }
        if (! ($state['direct_recipients_confirmed'] ?? false)) {
            throw ValidationException::withMessages([
                'data.direct_recipients_confirmed' => 'Confirm that the direct recipients agreed to receive marketing emails.',
            ]);
        }

        $eligible = $this->filterEligibleDirectAddresses($addresses);
        if ($eligible === []) {
            throw ValidationException::withMessages([
                'data.to' => 'All entered addresses are unsubscribed, bounced, or suppressed and cannot receive this campaign.',
            ]);
        }

        return $eligible;
    }

    /** @param list<mixed> $addresses
     *  @return list<string>
     */
    private function normalizedDirectAddresses(array $addresses): array
    {
        $normalized = [];
        foreach ($addresses as $address) {
            $email = mb_strtolower(trim((string) $address));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $normalized[] = $email;
            }
        }

        return array_values(array_unique($normalized));
    }

    /** @param list<string> $addresses
     *  @return list<string>
     */
    private function filterEligibleDirectAddresses(array $addresses): array
    {
        if ($addresses === []) {
            return [];
        }

        $suppressed = MarketingSuppression::query()
            ->whereIn(DB::raw('LOWER(email)'), $addresses)
            ->pluck('email')
            ->map(fn (string $email): string => mb_strtolower($email))
            ->all();
        $ineligibleContacts = MarketingContact::query()
            ->whereIn(DB::raw('LOWER(email)'), $addresses)
            ->where(fn ($query) => $query->where('subscription_status', '!=', 'subscribed')->orWhereNotNull('unsubscribed_at'))
            ->pluck('email')
            ->map(fn (string $email): string => mb_strtolower($email))
            ->all();
        $excluded = array_fill_keys([...$suppressed, ...$ineligibleContacts], true);

        return array_values(array_filter($addresses, fn (string $email): bool => ! isset($excluded[$email])));
    }

    /**
     * @return array<int|string, string>
     */
    private function searchableContacts(string $search): array
    {
        return MarketingContact::query()
            ->where('subscription_status', 'subscribed')
            ->whereNull('unsubscribed_at')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('marketing_suppressions')
                ->whereRaw('LOWER(marketing_suppressions.email) = LOWER(marketing_contacts.email)'))
            ->where(fn (Builder $query) => $query
                ->where('email', 'like', '%'.$search.'%')
                ->orWhere('name', 'like', '%'.$search.'%')
                ->orWhere('company', 'like', '%'.$search.'%'))
            ->orderBy('email')
            ->limit(50)
            ->pluck('email', 'id')
            ->all();
    }
}
