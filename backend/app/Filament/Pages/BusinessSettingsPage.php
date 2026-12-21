<?php

namespace App\Filament\Pages;

use App\Domain\Content\Models\Page as ContentPage;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Settings\Exceptions\SettingsRuleViolation;
use App\Domain\Settings\Services\BusinessSettings;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/** Settings → Business settings: order limits the owner sets (no hard-coding). */
class BusinessSettingsPage extends Page
{
    protected static ?string $slug = 'settings/business';

    protected static ?string $title = 'Business settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 1;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->is_staff && $user->is_active
            && $user->can(Permission::SettingsManage->value);
    }

    public function mount(): void
    {
        $this->form->fill(app(BusinessSettings::class)->values());
    }

    public function form(Schema $schema): Schema
    {
        $fields = [];
        foreach (BusinessSettings::definitions() as $key => $definition) {
            $fields[] = ($definition['type'] ?? null) === 'page'
                ? Select::make($key)->label($definition['label'])->helperText($definition['help'])->required()->searchable()
                    ->options(fn () => [0 => 'None (hide the tab)'] + ContentPage::query()->orderBy('title')->pluck('title', 'id')->all())
                : TextInput::make($key)->label($definition['label'])->helperText($definition['help'])
                    ->required()->numeric()->integer()->minValue($definition['min'])->maxValue($definition['max']);
        }

        return $schema->components($fields)->columns(2)->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Save')->submit('save')])]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        /** @var User $actor */
        $actor = auth()->user();

        try {
            app(BusinessSettings::class)->save($data, $actor);
        } catch (SettingsRuleViolation $e) {
            throw ValidationException::withMessages(['data.'.$e->field => $e->getMessage()]);
        }

        Notification::make()->success()->title('Business settings saved')->send();
    }
}
