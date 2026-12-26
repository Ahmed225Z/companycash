<?php

namespace App\Livewire\Concerns;

/**
 * Say what happened, in the corner every screen says it in.
 */
trait Toasts
{
    protected function toast(string $message, string $variant = 'success'): void
    {
        $this->dispatch('toast', message: $message, variant: $variant);
    }
}
