<?php

namespace App\Livewire\Admin\Content;

use App\Domain\Notifications\Services\WhatsAppUpdates;
use App\Livewire\Admin\Concerns\InteractsWithAdmin;
use App\Support\Phone;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Content > WhatsApp order updates (docs/api/WHATSAPP_UPDATES.md). One place for the owner to:
 *  - switch the feature on or off (off by default: customers see nothing), choose the SMS fallback and the quiet hours;
 *  - map each order event to its approved WhatsApp template (name, English and Arabic language codes, the variables in order);
 *  - see at a glance which events are ready, which miss a template, and whether WhatsApp is connected at all;
 *  - send a test of any event to their own number.
 * Opening needs notifications.view; every change needs notifications.edit (checked again in each action). The provider keys stay in
 * Settings > Messaging providers, sealed; nothing here shows or stores a key.
 */
class WhatsAppUpdatesPage extends Component
{
    use InteractsWithAdmin;

    /** The event being edited in the side panel, or null. */
    public ?string $editing = null;

    public bool $showEditor = false;

    /** @var array{on: bool, name: string, name_ar: string, language_en: string, language_ar: string, variables: list<string>} */
    public array $form = ['on' => true, 'name' => '', 'name_ar' => '', 'language_en' => 'en', 'language_ar' => 'ar', 'variables' => []];

    public string $quietFrom = '';

    public string $quietTo = '';

    public string $testEvent = 'order.confirmed';

    public string $testLocale = 'ar';

    public string $testNumber = '';

    public function mount(WhatsAppUpdates $updates): void
    {
        abort_unless($this->can('notifications.view'), 403);
        $q = $updates->quietHours();
        $this->quietFrom = (string) $q->from;
        $this->quietTo = (string) $q->to;
        $this->testNumber = (string) auth()->user()?->phone;
        $this->testLocale = app()->getLocale() === 'ar' ? 'ar' : 'en';
    }

    public function toggleEnabled(WhatsAppUpdates $updates): void
    {
        $this->authorizeEdit();
        $on = ! $updates->enabled();
        $updates->setEnabled($on, auth()->user());
        $this->toast(__($on ? 'whatsapp_updates_admin.toast_on' : 'whatsapp_updates_admin.toast_off'));
    }

    public function toggleFallback(WhatsAppUpdates $updates): void
    {
        $this->authorizeEdit();
        $on = ! $updates->smsFallback();
        $updates->setSmsFallback($on, auth()->user());
        $this->toast(__($on ? 'whatsapp_updates_admin.toast_fallback_on' : 'whatsapp_updates_admin.toast_fallback_off'));
    }

    public function saveQuiet(WhatsAppUpdates $updates): void
    {
        $this->authorizeEdit();
        $this->resetErrorBag('quiet');
        try {
            $updates->setQuietHours($this->quietFrom, $this->quietTo, auth()->user());
        } catch (ValidationException $e) {
            $this->addError('quiet', (string) collect($e->errors())->flatten()->first());

            return;
        }
        $this->toast(__('whatsapp_updates_admin.toast_quiet'));
    }

    public function edit(string $event, WhatsAppUpdates $updates): void
    {
        abort_unless(isset(WhatsAppUpdates::EVENTS[$event]), 404);
        $this->authorizeEdit();
        $this->resetErrorBag();
        $this->editing = $event;
        $this->form = $updates->template($event);
        $this->showEditor = true;
    }

    public function toggleVariable(string $variable): void
    {
        abort_unless($this->editing !== null && in_array($variable, WhatsAppUpdates::EVENTS[$this->editing]['variables'], true), 404);
        $vars = $this->form['variables'];
        $this->form['variables'] = in_array($variable, $vars, true) ? array_values(array_diff($vars, [$variable])) : [...$vars, $variable];
    }

    public function moveVariable(int $index, int $by): void
    {
        $vars = $this->form['variables'];
        $to = $index + $by;
        if (! isset($vars[$index], $vars[$to])) {
            return;
        }
        [$vars[$index], $vars[$to]] = [$vars[$to], $vars[$index]];
        $this->form['variables'] = array_values($vars);
    }

    public function saveTemplate(WhatsAppUpdates $updates): void
    {
        $this->authorizeEdit();
        abort_unless($this->editing !== null, 404);
        $this->resetErrorBag();
        try {
            $updates->saveTemplate($this->editing, $this->form, auth()->user());
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError('form.'.$field, (string) ($messages[0] ?? ''));
            }

            return;
        }
        $this->toast(__('whatsapp_updates_admin.toast_saved', ['name' => $this->eventName($this->editing)]));
        $this->showEditor = false;
        $this->editing = null;
    }

    public function toggleEvent(string $event, WhatsAppUpdates $updates): void
    {
        abort_unless(isset(WhatsAppUpdates::EVENTS[$event]), 404);
        $this->authorizeEdit();
        $t = $updates->template($event);
        $t['on'] = ! $t['on'];
        $updates->saveTemplate($event, $t, auth()->user());
        $this->toast(__($t['on'] ? 'whatsapp_updates_admin.toast_event_on' : 'whatsapp_updates_admin.toast_event_off', ['name' => $this->eventName($event)]));
    }

    public function sendTest(WhatsAppUpdates $updates): void
    {
        $this->authorizeEdit();
        $this->resetErrorBag('testNumber');
        abort_unless(isset(WhatsAppUpdates::EVENTS[$this->testEvent]), 404);
        $number = Phone::normalize($this->testNumber);
        if ($number === null) {
            $this->addError('testNumber', __('errors.phone_invalid'));

            return;
        }
        $this->attempt(function () use ($updates, $number) {
            $row = $updates->sendTest($this->testEvent, $number, $this->testLocale, auth()->user());
            $row->status === 'failed'
                ? $this->toast(__('whatsapp_updates_admin.test_failed', ['reason' => $row->error_code ?: $row->status]), 'error')
                : $this->toast(__('whatsapp_updates_admin.test_sent', ['phone' => Phone::mask($number)]));
        });
    }

    public function render(WhatsAppUpdates $updates)
    {
        $counts = $updates->sentCounts();
        $events = [];
        foreach (WhatsAppUpdates::EVENTS as $event => $meta) {
            $t = $updates->template($event);
            $events[] = ['key' => $event, 'name' => $this->eventName($event), 'urgent' => $meta['urgent'], 'template' => $t, 'status' => $updates->status($event),
                'sent' => $counts[$event] ?? 0];
        }
        $ready = count(array_filter($events, fn (array $e) => $e['status'] === WhatsAppUpdates::READY));
        $provider = $updates->provider();

        return view('livewire.admin.content.whatsapp-updates', [
            'enabled' => $updates->enabled(),
            'fallback' => $updates->smsFallback(),
            'provider' => $provider,
            'needsTemplates' => $updates->needsTemplates(),
            'events' => $events,
            'readyCount' => $ready,
            'canEdit' => $this->can('notifications.edit'),
            'providersUrl' => Route::has('admin.providers.index') ? route('admin.providers.index') : null,
            'rulesUrl' => route('admin.notification-rules'),
            'allowed' => $this->editing ? WhatsAppUpdates::EVENTS[$this->editing]['variables'] : [],
        ])->title(__('whatsapp_updates_admin.title'));
    }

    private function authorizeEdit(): void
    {
        abort_unless($this->can('notifications.edit'), 403);
    }

    private function eventName(string $event): string
    {
        return __('notification_rules_admin.ev.'.str_replace('.', '_', $event).'.name');
    }
}
