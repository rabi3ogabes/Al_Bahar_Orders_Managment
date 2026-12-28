<?php

namespace App\Livewire\Admin\Organization;

use App\Domain\Branding\Services\IntroWelcomeService;
use App\Livewire\Admin\Concerns\InteractsWithAdmin;
use App\Support\IntroSlides;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** The first page of the customer app's intro: a picture with words or a picture alone, with a live phone preview. Nothing reaches the app until Save. */
class IntroWelcomePage extends Component
{
    use InteractsWithAdmin, WithFileUploads;

    /** @var array{enabled: bool, layout: string, title_en: string, title_ar: string, body_en: string, body_ar: string} */
    public array $form = ['enabled' => false, 'layout' => 'image_text', 'title_en' => '', 'title_ar' => '', 'body_en' => '', 'body_ar' => ''];

    /** @var TemporaryUploadedFile|null */
    public $image = null;

    /** @var TemporaryUploadedFile|null */
    public $image_ar = null;

    /** The saved Arabic picture goes away on the next save. */
    public bool $dropArabic = false;

    public function mount(IntroWelcomeService $welcome): void
    {
        abort_unless($this->can('settings.view'), 403);
        $this->fillForm($welcome->page());
    }

    /** Every change a browser sends is an edit: only people who may edit can send one. */
    public function updating(string $name, mixed $value): void
    {
        $this->editorsOnly();
    }

    public function updatedImage(): void
    {
        $this->check('image');
    }

    public function updatedImageAr(): void
    {
        $this->dropArabic = false;
        $this->check('image_ar');
    }

    /** Forgets a picture that was chosen but not saved yet. */
    public function discard(string $slot): void
    {
        $this->editorsOnly();
        if (in_array($slot, ['image', 'image_ar'], true)) {
            $this->reset($slot);
            $this->resetValidation($slot);
        }
    }

    public function save(IntroWelcomeService $welcome): void
    {
        $this->editorsOnly();
        $this->resetValidation();
        try {
            $page = $this->attempt(fn () => $welcome->save($this->form, $this->image, $this->image_ar, $this->dropArabic));
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError(in_array($key, ['image', 'image_ar'], true) ? $key : 'form.'.$key, $messages[0]);
            }
            $this->toast(__('intro_welcome_admin.not_saved'), 'error');

            return;
        }
        if (! is_array($page)) {
            return;
        }
        $this->reset('image', 'image_ar', 'dropArabic');
        $this->fillForm($page);
        $this->toast($page['enabled'] ? __('intro_welcome_admin.saved_on') : __('intro_welcome_admin.saved_off'));
    }

    private function editorsOnly(): void
    {
        abort_unless($this->canGlobally('settings.edit'), 403);
    }

    private function check(string $slot): void
    {
        try {
            if ($this->{$slot} !== null) {
                IntroWelcomeService::check($this->{$slot}, $slot);
            }
        } catch (ValidationException $e) {
            $this->reset($slot);
            throw $e;
        }
    }

    /** @param array<string, mixed> $page */
    private function fillForm(array $page): void
    {
        $this->form = [
            'enabled' => $page['enabled'], 'layout' => $page['layout'],
            'title_en' => $page['title']['en'], 'title_ar' => $page['title']['ar'],
            'body_en' => $page['body']['en'], 'body_ar' => $page['body']['ar'],
        ];
    }

    public function render(IntroWelcomeService $welcome)
    {
        $page = $welcome->page();
        $pending = fn ($file): ?string => $file instanceof TemporaryUploadedFile && $file->isPreviewable() ? $file->temporaryUrl() : null;
        $storedAr = $this->dropArabic ? null : $welcome->url($page['image_ar']);
        $main = $pending($this->image) ?? $welcome->url($page['image']);

        return view('livewire.admin.organization.intro-welcome', [
            'canEdit' => $this->canGlobally('settings.edit'),
            'live' => $page['enabled'] && $page['image'] !== null,
            'stored' => $welcome->url($page['image']),
            'storedAr' => $storedAr,
            'preview' => ['en' => $main, 'ar' => $pending($this->image_ar) ?? $storedAr ?? $main],
            'limits' => ['title' => IntroSlides::TITLE_MAX, 'body' => IntroSlides::BODY_MAX],
        ])->title(__('intro_welcome_admin.title'));
    }
}
