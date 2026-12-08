<?php

namespace App\Filament\Marketing\Pages;

use App\Mail\MarketingCampaignMail;
use App\Models\MarketingChannel;
use App\Services\MarketingDailyQuota;
use App\Services\MarketingSmtpTransport;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class EmailChannelSettings extends Page
{
    protected static ?string $slug = 'email-channel-settings';

    protected static ?string $navigationGroup = 'Email Marketing';

    protected static ?string $navigationLabel = 'SMTP channel';

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?int $navigationSort = 50;

    protected static string $view = 'filament.marketing.pages.email-channel-settings';

    public ?array $data = [];

    public bool $hasSavedChannel = false;

    public static function canAccess(): bool
    {
        return auth()->user()?->user_role === 'admin';
    }

    public function mount(): void
    {
        $channel = MarketingChannel::query()->first();
        $this->hasSavedChannel = $channel !== null;
        $this->form->fill([
            'host' => $channel?->host,
            'port' => $channel?->port ?? 587,
            'encryption' => $channel?->encryption ?? 'tls',
            'username' => $channel?->username,
            'from_address' => $channel?->from_address,
            'from_name' => $channel?->from_name,
            'reply_to' => $channel?->reply_to,
            'email_signature' => $channel?->email_signature,
            'daily_limit' => $channel?->daily_limit ?? 100,
            'password' => null,
            'webhook_secret' => null,
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('SMTP connection')
                    ->description('Credentials are encrypted at rest. Leave the password blank to keep the current password.')
                    ->schema([
                        Forms\Components\TextInput::make('host')->required()->maxLength(255),
                        Forms\Components\TextInput::make('port')->numeric()->required()->minValue(1)->maxValue(65535)->default(587),
                        Forms\Components\Select::make('encryption')
                            ->options(['tls' => 'TLS / STARTTLS', 'ssl' => 'SSL', 'none' => 'None'])
                            ->required(),
                        Forms\Components\TextInput::make('username')->maxLength(255),
                        Forms\Components\TextInput::make('password')
                            ->password()
                            ->revealable()
                            ->dehydrated(fn (?string $state): bool => filled($state)),
                        Forms\Components\TextInput::make('from_address')->email()->required()->maxLength(255),
                        Forms\Components\TextInput::make('from_name')->required()->maxLength(255),
                        Forms\Components\TextInput::make('reply_to')->email()->maxLength(255),
                        Forms\Components\RichEditor::make('email_signature')
                            ->label('Global email signature')
                            ->helperText('Used for every campaign sent from this channel’s From email address. Personalization fields such as {{first_name}} and {{company}} are supported.'),
                        Forms\Components\TextInput::make('daily_limit')
                            ->label('Daily send limit')
                            ->numeric()
                            ->required()
                            ->minValue(1)
                            ->maxValue(100000)
                            ->helperText('Shared by campaigns and test sends. Defaults to the legacy 100-email limit.'),
                        Forms\Components\TextInput::make('webhook_secret')
                            ->password()
                            ->revealable()
                            ->helperText('Optional shared secret for '.route('email-marketing.provider-events').'. Send event_id, type, campaign_id, email, and occurred_at; use the X-Marketing-Webhook-Secret header. Leave blank to keep the current secret.'),
                    ])
                    ->columns(2),
                Forms\Components\Section::make('Background campaign delivery')
                    ->description('Campaigns are delivered by a separate queue worker so the admin page can return immediately.')
                    ->schema([
                        Forms\Components\Placeholder::make('marketing_worker_setup')
                            ->label('Keep the worker running')
                            ->content('Local development: run composer dev. Production: install deploy/supervisor/marketing-queue-worker.conf.example with your app path and PHP/web user, then enable it with Supervisor. Check status with supervisorctl status ct-app-marketing-worker. The worker starts at boot and restarts automatically.'),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $channel = MarketingChannel::query()->first() ?? new MarketingChannel;

        if (filled($state['username'] ?? null) && blank($state['password'] ?? null) && blank($channel->password)) {
            throw ValidationException::withMessages([
                'data.password' => 'A password is required when SMTP authentication is enabled.',
            ]);
        }

        $channel->fill(collect($state)->except(['password', 'webhook_secret'])->all());
        if (filled($state['password'] ?? null)) {
            $channel->password = $state['password'];
        }
        if (filled($state['webhook_secret'] ?? null)) {
            $channel->webhook_secret = $state['webhook_secret'];
        }
        $channel->is_active = true;
        $channel->save();
        $this->hasSavedChannel = true;

        Notification::make()->title('SMTP channel saved')->success()->send();
    }

    public function sendTest(): void
    {
        $channel = MarketingChannel::query()->where('is_active', true)->firstOrFail();
        app(MarketingSmtpTransport::class)->configure($channel);
        if (! app(MarketingDailyQuota::class)->reserve((int) $channel->daily_limit)) {
            throw ValidationException::withMessages(['channel' => 'The daily marketing email limit has been reached.']);
        }

        Mail::mailer('marketing')->to(auth()->user()->email)->send(new MarketingCampaignMail(
            'Email marketing SMTP test',
            '<p>Your email marketing SMTP channel is working.</p>',
            $channel->from_address,
            $channel->from_name,
            $channel->reply_to,
        ));

        Notification::make()->title('Test email sent to your account email')->success()->send();
    }
}
