<?php

use GeorgeBuilds\Molecule\Tests\Support\BrowserStructures;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public string $scenario = 'identifier';

    #[Locked]
    public int $count = 1;

    public string $source = '4HHB';

    public string $fallback = 'CCO';

    public string $style = 'stick';

    public string $mode = 'interactive';

    public string $width = '100%';

    public int $updates = 0;

    public bool $visible = true;

    public ?string $largeRaw = null;

    public function mount(): void
    {
        if ($this->scenario === '6vxx') {
            $this->source = '6VXX';
        } elseif ($this->scenario === 'slow') {
            $this->source = 'SLOW';
        }

        if ($this->scenario === 'oversize-raw') {
            $this->largeRaw = BrowserStructures::sdf(large: true);
        }
    }

    public function flipStyle(): void
    {
        $this->style = $this->style === 'stick' ? 'sphere' : 'stick';
    }

    public function flipMode(): void
    {
        $this->mode = $this->mode === 'interactive' ? 'static' : 'interactive';
    }

    public function rotate(): void
    {
        $this->mode = 'rotating';
    }

    public function flipWidth(): void
    {
        $this->width = $this->width === '100%' ? '80%' : '100%';
    }

    public function updateCounter(): void
    {
        $this->updates++;
    }

    public function toggle(): void
    {
        $this->visible = ! $this->visible;
    }

    public function revoke(): void
    {
        session()->put('viewer-access', false);
    }
};
?>

<div>
    <label for="source">Molecule</label>
    <select id="source" wire:model.live.change="source">
        <option value="4HHB">First structure</option>
        <option value="6VXX">Second structure</option>
        <option value="BAD">Invalid structure</option>
        <option value="SLOW">Slow structure</option>
    </select>
    <label for="fallback">Lower priority source</label>
    <input id="fallback" wire:model.live.change="fallback">
    <button type="button" wire:click="updateCounter">Update counter</button>
    <output aria-label="Counter">{{ $updates }}</output>
    <button type="button" wire:click="flipStyle">Change style</button>
    <button type="button" wire:click="flipMode">Change mode</button>
    <button type="button" wire:click="rotate">Rotate</button>
    <button type="button" wire:click="flipWidth">Change width</button>
    <button type="button" wire:click="toggle">Toggle viewers</button>
    <button type="button" wire:click="revoke">Revoke access</button>
    @if($visible && $scenario !== 'empty')
        @if(in_array($scenario, ['lazy', 'lazy-raw'], true))
            <div class="qualification-spacer"></div>
        @endif
        @for($slot = 0; $slot < $count; $slot++)
            @if($scenario === 'reference')
                <livewire:molecule :key="'viewer-'.$slot" structure-ref="private-sdf" :style="$style" :mode="$mode" :width="$width" />
            @elseif($scenario === 'reference-pdb')
                <livewire:molecule :key="'viewer-'.$slot" structure-ref="private-pdb" :style="$style" :mode="$mode" :width="$width" />
            @elseif(in_array($scenario, ['raw', 'oversize-raw'], true))
                <livewire:molecule :key="'viewer-'.$slot" :sdf="$largeRaw ?? BrowserStructures::sdf()" :style="$style" :mode="$mode" :width="$width" />
            @elseif($scenario === 'lazy')
                <livewire:molecule lazy :key="'viewer-'.$slot" :pdb="$source" :style="$style" :mode="$mode" :width="$width" />
            @elseif($scenario === 'lazy-raw')
                <livewire:molecule lazy :key="'viewer-'.$slot" :sdf="BrowserStructures::sdf()" :style="$style" :mode="$mode" :width="$width" />
            @elseif($scenario === 'defer')
                <livewire:molecule defer :key="'viewer-'.$slot" :pdb="$source" :style="$style" :mode="$mode" :width="$width" />
            @else
                <livewire:molecule :key="'viewer-'.$slot" :pdb="$source" :smiles="$fallback" :style="$style" :mode="$mode" :width="$width" />
            @endif
        @endfor
    @endif
</div>
