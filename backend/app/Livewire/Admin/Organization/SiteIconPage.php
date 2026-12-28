<?php

namespace App\Livewire\Admin\Organization;

use App\Domain\Branding\Services\SiteIconService;
use App\Livewire\Admin\Concerns\InteractsWithAdmin;
use App\Livewire\Admin\Concerns\StoresCatalogMedia;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** The website icon. Only the owner (super admin) may open the page or change it: every action checks again on the server. */
class SiteIconPage extends Component
{
    use InteractsWithAdmin;
    use StoresCatalogMedia;
    use WithFileUploads;

    /** @var TemporaryUploadedFile|null */
    public $image = null;

    public string $background = SiteIconService::DEFAULT_BACKGROUND;

    public function mount(): void
    {
        $this->ownerOnly();
    }

    private function ownerOnly(): void
    {
        abort_unless((bool) auth()->user()?->isSuperAdmin(), 403);
    }

    public function updatedImage(): void
    {
        $this->ownerOnly();
        $this->validateOnly('image');
    }

    protected function rules(): array
    {
        $min = SiteIconService::MIN_SIZE;
        $max = SiteIconService::MAX_SIZE;

        return [
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', "dimensions:ratio=1/1,min_width=$min,max_width=$max"],
            'background' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ];
    }

    protected function messages(): array
    {
        return ['image.dimensions' => __('site_icon_admin.wrong_size', ['min' => SiteIconService::MIN_SIZE, 'max' => SiteIconService::MAX_SIZE])];
    }

    protected function validationAttributes(): array
    {
        return ['image' => __('site_icon_admin.picture'), 'background' => __('site_icon_admin.background')];
    }

    public function save(SiteIconService $icons): void
    {
        $this->ownerOnly();
        $this->validate();
        if ($this->attempt(fn () => $icons->replace($this->image->getRealPath(), $this->background), __('site_icon_admin.saved'))) {
            $this->image = null;
        }
    }

    /** One of the ready-made designs: in use at once, no upload. */
    public function choose(SiteIconService $icons, string $preset): void
    {
        $this->ownerOnly();
        if ($this->attempt(fn () => $icons->usePreset($preset), __('site_icon_admin.saved'))) {
            $this->image = null;
            $this->resetValidation();
        }
    }

    public function restore(SiteIconService $icons): void
    {
        $this->ownerOnly();
        $this->attempt(fn () => $icons->reset(), __('site_icon_admin.restored'));
        $this->image = null;
    }

    public function render(SiteIconService $icons)
    {
        return view('livewire.admin.organization.site-icon', [
            'current' => $icons->url('icon-512.png') ?? asset('brand/logo-mark.svg'),
            'favicon' => $icons->isCustom() ? $icons->faviconUrl() : $icons->markUrl(),
            'mark' => $icons->markUrl(),
            'custom' => $icons->isCustom(),
            'active' => $icons->isCustom() ? ($icons->activePreset() ?? 'own') : 'original',
            'choices' => ['original' => asset('brand/logo-mark.svg')] + collect(SiteIconService::PRESETS)->mapWithKeys(fn (string $key) => [$key => asset("brand/icon-presets/$key.png")])->all(),
        ])->title(__('site_icon_admin.title'));
    }
}
