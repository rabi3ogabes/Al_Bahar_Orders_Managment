<?php

namespace App\Livewire\Admin\Content;

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Branding\Services\SiteIconService;
use App\Domain\Cms\Services\AppFooterService;
use App\Domain\Cms\Services\ThemeService;
use App\Livewire\Admin\Concerns\InteractsWithAdmin;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** Appearance > App footer: the style and destinations of the customer app's bottom menu. */
class AppFooterIndex extends Component
{
    use InteractsWithAdmin, WithFileUploads;

    /** An own picture for the Auctions / Offers button, chosen but not saved yet. @var TemporaryUploadedFile|null */
    public $picture = null;

    /** The word and icon each of the two buttons had, so switching back and forth before saving loses nothing. @var array<string, array<string, mixed>> */
    public array $looks = [];

    /** @var array<string, mixed> */
    public array $form = [];

    /** The last saved footer, to know when there is something to save. @var array<string, mixed> */
    public array $baseline = [];

    public bool $justSaved = false;

    public function mount(AppFooterService $footer): void
    {
        abort_unless($this->can('cms.view'), 403);
        $this->baseline = $footer->config();
        $this->form = $this->baseline;
    }

    /** Set when the middle button had to go back to "None" because its item was switched off, removed or changed (the page explains it once). */
    public bool $centerReset = false;

    public function updated(string $name = ''): void
    {
        $this->justSaved = false;
        // Another icon, or another destination, takes the button's picture away: one or the other shows, never both.
        if (preg_match('/^form\.items\.(\d+)\.(icon|key)$/', $name, $m) && isset($this->form['items'][(int) $m[1]])) {
            unset($this->form['items'][(int) $m[1]]['image']);
        }
        $this->normaliseCenter();
    }

    /** Only people who may edit can choose a file. */
    public function updatedPicture(): void
    {
        abort_unless($this->can('cms.edit'), 403);
        try {
            if ($this->picture !== null) {
                AppFooterService::checkPicture($this->picture);
            }
        } catch (ValidationException $e) {
            $this->reset('picture');
            throw $e;
        }
    }

    /** Which of the two the menu shows: `auctions`, `deals`, `off` (neither) or `both` (the owner put them in side by side). */
    private function special(): string
    {
        $on = collect($this->form['items'] ?? [])->filter(fn ($i) => filter_var($i['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN))->pluck('key')->intersect(AppFooterService::SPECIAL)->values();

        return match ($on->count()) {
            0 => 'off', 1 => (string) $on[0], default => 'both'
        };
    }

    /**
     * The Auctions / Offers button: one of the two, or off. Switching puts the other one in the same place (raised or not, as it was); off hides
     * both and keeps their place and look for later.
     */
    public function pickSpecial(string $which): void
    {
        abort_unless($this->can('cms.edit'), 403);
        if (! in_array($which, [...AppFooterService::SPECIAL, 'off'], true)) {
            return;
        }
        $items = array_values($this->form['items']);
        foreach ($items as $item) {
            if (in_array($item['key'], AppFooterService::SPECIAL, true)) {
                $this->looks[$item['key']] = $item;
            }
        }
        $raised = ($this->form['center'] ?? 'none') !== 'none';
        $at = collect($items)->search(fn ($i) => in_array($i['key'], AppFooterService::SPECIAL, true));

        if ($which === 'off') {
            $items = array_map(fn ($i) => in_array($i['key'], AppFooterService::SPECIAL, true) ? ['enabled' => false] + $i : $i, $items);
            if (collect($items)->where('enabled', true)->count() < AppFooterService::MIN_ENABLED) {
                $this->toast(__('footer_admin.err_min_enabled', ['n' => AppFooterService::MIN_ENABLED]), 'warning');

                return;
            }
            $this->form['center'] = 'none';
        } else {
            if ($at === false && count($items) >= AppFooterService::MAX_ITEMS) {
                $this->toast(__('footer_admin.center_full', ['max' => AppFooterService::MAX_ITEMS]), 'warning');

                return;
            }
            $new = ['enabled' => true] + ($this->looks[$which] ?? ['key' => $which, 'icon' => null, 'label_en' => null, 'label_ar' => null]);
            // The middle of the bar is where a new one goes.
            array_splice($items, $at === false ? intdiv(count($items), 2) : (int) $at, $at === false ? 0 : 1, [$new]);
            $items = collect($items)->reject(fn ($i, $n) => in_array($i['key'], AppFooterService::SPECIAL, true) && $i['key'] !== $which)
                ->unique('key')->values()->all();
            $this->form['center'] = $raised ? $which : 'none';
        }
        $this->form['items'] = $items;
        $this->centerReset = false;
        $this->justSaved = false;
        $this->reset('picture');
        $this->resetValidation();
    }

    /** The icon of the Auctions / Offers button: one of the app's icons, or a ready-made picture ("preset:dhow"). */
    public function pickIcon(string $icon): void
    {
        abort_unless($this->can('cms.edit'), 403);
        $at = $this->specialIndex();
        if ($at === null) {
            return;
        }
        unset($this->form['items'][$at]['image']);
        if (in_array($icon, AppFooterService::ICONS, true)) {
            $this->form['items'][$at]['icon'] = $icon;
        } elseif (str_starts_with($icon, 'preset:') && in_array(substr($icon, 7), SiteIconService::PRESETS, true)) {
            $this->form['items'][$at]['image'] = $icon;
        }
        $this->reset('picture');
        $this->resetValidation('picture');
        $this->justSaved = false;
    }

    private function specialIndex(): ?int
    {
        $which = $this->special();
        $at = in_array($which, AppFooterService::SPECIAL, true) ? array_search($which, array_column($this->form['items'], 'key'), true) : false;

        return $at === false ? null : (int) $at;
    }

    /**
     * The middle button: None, Auctions or Deals. Choosing one switches that item on (adding it when it is not in the menu yet and there is room),
     * and the bar then draws it as the raised round button in the exact middle. Everything else stays as it was.
     */
    public function pickCenter(string $center): void
    {
        abort_unless($this->can('cms.edit'), 403);
        if (! in_array($center, AppFooterService::CENTERS, true)) {
            return;
        }
        $this->centerReset = false;
        if ($center === 'none') {
            $this->form['center'] = 'none';
            $this->justSaved = false;

            return;
        }
        $items = array_values($this->form['items']);
        $at = array_search($center, array_column($items, 'key'), true);
        if ($at === false) {
            if (count($items) >= AppFooterService::MAX_ITEMS) {
                $this->toast(__('footer_admin.center_full', ['max' => AppFooterService::MAX_ITEMS]), 'warning');

                return;
            }
            $items[] = ['key' => $center, 'enabled' => true, 'icon' => null, 'label_en' => null, 'label_ar' => null];
        } else {
            $items[$at]['enabled'] = true;
        }
        $this->form['items'] = $items;
        $this->form['center'] = $center;
        $this->justSaved = false;
    }

    /** A middle button whose item is no longer in the menu (or switched off) cannot stay: it goes back to None, and the page says so. */
    private function normaliseCenter(): void
    {
        $center = (string) ($this->form['center'] ?? 'none');
        if ($center === 'none') {
            return;
        }
        $on = collect($this->form['items'] ?? [])->contains(fn ($i) => ($i['key'] ?? null) === $center && filter_var($i['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN));
        if (! $on) {
            $this->form['center'] = 'none';
            $this->centerReset = true;
        }
    }

    public function pickDesign(string $design): void
    {
        abort_unless($this->can('cms.edit'), 403);
        if (in_array($design, AppFooterService::DESIGNS, true)) {
            $this->form['design'] = $design;
            $this->justSaved = false;
        }
    }

    public function move(int $index, int $by): void
    {
        abort_unless($this->can('cms.edit'), 403);
        $items = array_values($this->form['items']);
        $to = $index + $by;
        if (! isset($items[$index], $items[$to])) {
            return;
        }
        [$items[$index], $items[$to]] = [$items[$to], $items[$index]];
        $this->form['items'] = $items;
        $this->justSaved = false;
    }

    public function addItem(): void
    {
        abort_unless($this->can('cms.edit'), 403);
        $used = array_column($this->form['items'], 'key');
        $free = array_values(array_diff(AppFooterService::ITEMS, $used));
        if (count($this->form['items']) >= AppFooterService::MAX_ITEMS || ! $free) {
            return;
        }
        $this->form['items'][] = ['key' => $free[0], 'enabled' => true, 'icon' => null, 'label_en' => null, 'label_ar' => null];
        $this->justSaved = false;
    }

    public function removeItem(int $index): void
    {
        abort_unless($this->can('cms.edit'), 403);
        $items = array_values($this->form['items']);
        if (count($items) <= AppFooterService::MIN_ENABLED || ($items[$index]['key'] ?? null) === 'home') {
            return;
        }
        unset($items[$index]);
        $this->form['items'] = array_values($items);
        $this->justSaved = false;
        $this->normaliseCenter();
    }

    public function clearAccent(): void
    {
        $this->form['accent'] = null;
        $this->justSaved = false;
    }

    public function save(AppFooterService $footer, AuditLogger $audit): void
    {
        abort_unless($this->can('cms.edit'), 403);
        $this->resetValidation();
        $form = $this->form;
        try {
            if ($this->picture !== null && ($at = $this->specialIndex()) !== null) {
                $footer->validate($form); // nothing is stored for a menu that cannot be saved
                $form['items'][$at]['image'] = $footer->storePicture($this->picture);
            }
            $clean = $footer->save($form);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                foreach ($messages as $m) {
                    $this->addError($key === 'picture' ? $key : 'form.'.$key, $m);
                }
            }

            return;
        }
        $audit->log('cms.footer_updated', 'AppFooter', $this->baseline, $clean);
        $this->baseline = $this->form = $clean;
        $this->reset('picture', 'looks');
        $this->justSaved = true;
        $this->toast(__('admin.saved'));
    }

    public function resetToDefault(AppFooterService $footer, AuditLogger $audit): void
    {
        abort_unless($this->can('cms.edit'), 403);
        $this->resetValidation();
        $clean = $footer->reset();
        $audit->log('cms.footer_reset', 'AppFooter', $this->baseline, $clean);
        $this->baseline = $this->form = $clean;
        $this->reset('picture', 'looks');
        $this->justSaved = false;
        $this->toast(__('footer_admin.reset_done'));
    }

    /** Whether the form differs from what is saved (ignoring empty-vs-null label noise). */
    private function isDirty(AppFooterService $footer): bool
    {
        if ($this->picture !== null) {
            return true;
        }
        try {
            $current = $footer->validate($this->form);
        } catch (ValidationException) {
            return true; // not valid yet: let the admin press Save to see what is wrong
        }

        return $current !== $this->baseline;
    }

    public function render(AppFooterService $footer, ThemeService $themes)
    {
        $special = $this->special();
        $at = $this->specialIndex();
        $pending = $this->picture instanceof TemporaryUploadedFile && $this->picture->isPreviewable() ? $this->picture->temporaryUrl() : null;
        $image = $at === null ? null : ($this->form['items'][$at]['image'] ?? null);
        $pictures = [];
        foreach ($this->form['items'] as $i => $item) {
            $pictures[$item['key']] = $i === $at && $pending ? $pending : $footer->pictureUrl(is_string($item['image'] ?? null) ? $item['image'] : null);
        }

        return view('livewire.admin.content.app-footer', [
            'special' => $special, 'specialItem' => $at === null ? null : $this->form['items'][$at], 'pictures' => $pictures, 'presets' => SiteIconService::PRESETS,
            'ownPicture' => $pending ?? (is_string($image) && ! str_starts_with($image, 'preset:') ? $footer->pictureUrl($image) : null),
            'dirty' => $this->isDirty($footer),
            'primary' => $themes->active()?->colors['primary'] ?? '#8A1538',
            'canEdit' => $this->can('cms.edit'),
            'designs' => AppFooterService::DESIGNS, 'itemKeys' => AppFooterService::ITEMS, 'icons' => AppFooterService::ICONS,
            'defaultIcons' => AppFooterService::DEFAULT_ICONS, 'max' => AppFooterService::MAX_ITEMS, 'centers' => AppFooterService::CENTERS,
        ])->title(__('footer_admin.title'));
    }
}
