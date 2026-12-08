<?php

namespace App\Filament\Marketing\Pages;

use App\Models\MarketingSetting;
use App\Models\User;
use App\Services\MarketingAccess;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class MarketingAccessSettings extends Page
{
    protected static ?string $slug = 'marketing-access-settings';

    protected static ?string $navigationGroup = 'Email Marketing';

    protected static ?string $navigationLabel = 'Access settings';

    protected static ?string $navigationIcon = 'heroicon-o-lock-closed';

    protected static ?int $navigationSort = 60;

    protected static string $view = 'filament.marketing.pages.marketing-access-settings';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->user_role === 'admin';
    }

    public function mount(): void
    {
        $this->form->fill(['allowed_roles' => MarketingAccess::allowedRoles()]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Roles allowed to use email marketing')
                    ->description('Admins always have access. These roles receive access to this marketing panel only, not the admin panel.')
                    ->schema([
                        Forms\Components\CheckboxList::make('allowed_roles')
                            ->options(fn (): array => User::query()
                                ->whereNotNull('user_role')
                                ->where('user_role', '!=', 'admin')
                                ->distinct()
                                ->orderBy('user_role')
                                ->pluck('user_role', 'user_role')
                                ->all())
                            ->columns(3),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $allowedRoles = User::query()
            ->whereNotNull('user_role')
            ->where('user_role', '!=', 'admin')
            ->distinct()
            ->pluck('user_role')
            ->all();
        $roles = array_values(array_intersect($this->form->getState()['allowed_roles'] ?? [], $allowedRoles));

        MarketingSetting::query()->updateOrCreate(
            ['key' => 'allowed_roles'],
            ['value' => $roles],
        );

        Notification::make()->title('Email marketing access updated')->success()->send();
    }
}
