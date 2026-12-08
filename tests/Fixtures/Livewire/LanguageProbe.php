<?php

namespace Tests\Fixtures\Livewire;

use Livewire\Component;

/**
 * A minimal component used only by tests: it reports the language it is rendered in.
 */
class LanguageProbe extends Component
{
    public string $shown = '';

    public function show(): void
    {
        $this->shown = app()->getLocale();
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div>{{ __('services.water') }} / {{ $shown }}</div>
        BLADE;
    }
}
