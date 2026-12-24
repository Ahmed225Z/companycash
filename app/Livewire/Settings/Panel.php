<?php

namespace App\Livewire\Settings;

use App\Support\CompanyMark;
use App\Support\Format;
use App\Support\Locale;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Lang;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The settings screen.
 *
 * It keeps no list of its own. The fields, their order, which card each
 * one sits in, what control it gets and what may be stored in it are all
 * read from App\Support\Settings — DEFAULTS, GROUPS, KINDS and rules() —
 * so a setting added there turns up here with the right control and the
 * right validation, and there is no second list to fall out of step
 * (D-068). What this file owns is only the part that is genuinely about
 * being read by a person: what the twelve months are called, and what a
 * currency looks like in the language on screen.
 *
 * Everything is saved at once by one button, except the logo. A file is
 * not a value somebody is still editing — it is chosen, and then it is
 * either there or it is not — so it is kept the moment it is picked and
 * says so, which is also the only way the picture above the field can be
 * the picture that was stored.
 *
 * Nothing here writes to the database directly: Settings::set is the one
 * writer, and it is what clears the cached map every other screen reads
 * its figures through.
 */
class Panel extends Component
{
    use WithFileUploads;

    /**
     * Every setting as the form has it, by key.
     *
     * @var array<string, mixed>
     */
    public array $values = [];

    /** The file being picked, between the browser and the disk. */
    public mixed $logo = null;

    public function mount(): void
    {
        $this->read();
    }

    /**
     * Store what the form holds.
     */
    public function save(): void
    {
        $validated = $this->validate()['values'];

        foreach ($validated as $key => $value) {
            Settings::set($key, $this->cast($key, $value));
        }

        // Read back rather than keeping what was typed: a value stored as
        // an integer or as null has to show on screen the way it is kept,
        // or the form and the database disagree the moment they are saved.
        $this->read();

        $this->dispatch('toast', message: __('settings.messages.saved'), variant: 'success');
    }

    /**
     * A picked file is kept at once.
     */
    public function updatedLogo(): void
    {
        $this->validateOnly('logo');

        if (! $this->logo instanceof TemporaryUploadedFile) {
            return;
        }

        CompanyMark::keep($this->logo->store(CompanyMark::DIRECTORY, CompanyMark::DISK));

        $this->logo = null;
        $this->read();

        $this->dispatch('toast', message: __('settings.messages.logo_uploaded'), variant: 'success');
    }

    public function removeLogo(): void
    {
        CompanyMark::forget();

        $this->logo = null;
        $this->read();

        $this->dispatch('toast', message: __('settings.messages.logo_removed'), variant: 'success');
    }

    /**
     * Put one setting back to the value it had before anybody touched it.
     *
     * Forgetting the row rather than writing the default into it, so the
     * setting goes on being whatever the system decides it should be
     * rather than being frozen at today's answer.
     */
    public function restore(string $key): void
    {
        if (! array_key_exists($key, Settings::plain())) {
            return;
        }

        $key === 'company_logo' ? CompanyMark::forget() : Settings::forget($key);

        $this->read();

        $this->dispatch('toast', message: __('settings.messages.reset'), variant: 'success');
    }

    public function render(): View
    {
        $stored = Settings::all();

        $fields = [];

        foreach (Settings::plain() as $key => $kind) {
            $fields[Settings::GROUPS[$key]][] = [
                'key' => $key,
                'kind' => $kind,
                'label' => __('settings.fields.'.$key),
                'hint' => $this->hint($key),
                'options' => $this->options($key),
                // Whether this one has been moved off its default, which
                // is the only time offering to put it back means
                // anything. A key with no row at all is already on its
                // default — asking whether its value differs would make
                // every unsaved setting look changed.
                'changed' => array_key_exists($key, $stored)
                    && $stored[$key] !== Settings::DEFAULTS[$key],
            ];
        }

        return view('livewire.settings.panel', [
            'groups' => $fields,
            'logoUrl' => CompanyMark::url(),
            'accept' => '.'.implode(',.', CompanyMark::MIMES),
            // What the file may be, said in a sentence rather than
            // assembled in the template: the formats and the size are
            // the code's, and the wording around them is the
            // translation's.
            'logoHint' => __('settings.hints.logo_file', [
                'formats' => implode(' · ', CompanyMark::MIMES),
                'size' => Format::number(max(1, intdiv(CompanyMark::MAX_KILOBYTES, 1024))),
            ]),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        $rules = ['logo' => [
            'nullable',
            'image',
            'mimes:'.implode(',', CompanyMark::MIMES),
            'max:'.CompanyMark::MAX_KILOBYTES,
        ]];

        foreach (Settings::plainRules() as $key => $rule) {
            $rules['values.'.$key] = $rule;
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        $names = ['logo' => __('settings.fields.company_logo')];

        foreach (array_keys(Settings::plainRules()) as $key) {
            $names['values.'.$key] = __('settings.fields.'.$key);
        }

        return $names;
    }

    /**
     * The settings as they stand, ready for a form.
     */
    private function read(): void
    {
        // Only the plain ones. A dated setting is not a value this form
        // can hold: it is changed from a day, against the timeline it
        // already has, which is what the card below this one is for.
        $values = array_intersect_key(Settings::effective(), Settings::plain());

        // An empty field is how "no ceiling" is typed, and how it comes
        // back from the browser; null is how it is kept.
        $values['global_monthly_max'] = $values['global_monthly_max'] === null
            ? ''
            : (string) $values['global_monthly_max'];

        $this->values = $values;
    }

    /**
     * One value on its way into storage.
     */
    private function cast(string $key, mixed $value): mixed
    {
        return match ($key) {
            'show_hijri' => (bool) $value,
            'fiscal_year_start_month', 'warn_threshold_percent' => (int) $value,
            'global_monthly_max' => $value === null || $value === '' ? null : Money::of($value),
            'company_name' => trim((string) $value),
            default => $value,
        };
    }

    /**
     * What a field says under itself, where there is something to say.
     */
    private function hint(string $key): ?string
    {
        $line = 'settings.hints.'.$key;

        if (! Lang::has($line)) {
            return null;
        }

        // The one hint that is a figure rather than a sentence: with no
        // ceiling set there is nothing for the warning to be a share of,
        // and saying so is more use than repeating the instruction.
        return $key === 'global_monthly_max' && $this->values['global_monthly_max'] === ''
            ? __($line).' '.__('settings.messages.no_global_max')
            : __($line);
    }

    /**
     * What a closed list offers, in the language on screen.
     *
     * @return array<string, string>
     */
    private function options(string $key): array
    {
        return match ($key) {
            'default_currency' => $this->currencies(),
            'default_locale' => $this->locales(),
            'default_theme' => [
                'light' => __('common.theme_light'),
                'dark' => __('common.theme_dark'),
                'system' => __('common.theme_system'),
            ],
            'numerals' => [
                Format::LATIN => __('settings.options.numerals_latin'),
                Format::ARABIC => __('settings.options.numerals_arabic'),
            ],
            'fiscal_year_start_month' => $this->months(),
            default => [],
        };
    }

    /**
     * @return array<string, string>
     */
    private function currencies(): array
    {
        $currencies = [];

        foreach (Settings::currencies() as $code) {
            // The code and the name both: the code is what is stored and
            // what an exported file carries, and the name is what the
            // reader of this page recognises. In English the two are the
            // same word — the translations there write amounts as
            // "1,200.00 EGP" on purpose — and "EGP — EGP" is not a
            // choice anybody is helped by reading twice.
            $symbol = Format::currencySymbol($code);

            $currencies[$code] = $symbol === $code ? $code : $code.' — '.$symbol;
        }

        return $currencies;
    }

    /**
     * @return array<string, string>
     */
    private function locales(): array
    {
        $locales = [];

        foreach (Locale::supported() as $code) {
            $locales[$code] = __('settings.options.locale_'.$code);
        }

        return $locales;
    }

    /**
     * @return array<string, string>
     */
    private function months(): array
    {
        $months = [];

        for ($month = 1; $month <= 12; $month++) {
            $months[(string) $month] = Carbon::create(2026, $month, 1)->translatedFormat('F');
        }

        return $months;
    }
}
