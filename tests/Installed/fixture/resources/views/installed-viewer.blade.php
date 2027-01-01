<?php

use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    public string $source = '4HHB';

    #[Locked]
    public bool $lazyViewer = false;

    #[Locked]
    public bool $privateViewer = false;

    public function revoke(): void
    {
        session()->put('viewer-access', false);
    }
};
?>

<div>
    @if($privateViewer)
        <button type="button" wire:click="revoke">Revoke access</button>
        <livewire:molecule structure-ref="fixture" />
    @else
        <label for="source">Structure</label>
        <select id="source" wire:model.live.change="source">
            <option value="4HHB">First</option>
            <option value="6VXX">Second</option>
        </select>
        @if($lazyViewer)
            <div data-spacer style="height: 180vh"></div>
            <livewire:molecule lazy :pdb="$source" />
        @else
            <livewire:molecule :pdb="$source" />
        @endif
    @endif
</div>
