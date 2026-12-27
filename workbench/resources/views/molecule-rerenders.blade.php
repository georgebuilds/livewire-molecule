<?php

use Livewire\Component;

new class extends Component
{
    public string $molecule = 'ethanol';

    public function structure(): ?string
    {
        return match ($this->molecule) {
            'ethanol' => <<<'SDF'
                Ethanol
                  Workbench

                  3  2  0  0  0  0            999 V2000
                   -1.2000    0.0000    0.0000 C   0  0  0  0  0  0  0  0  0  0  0  0
                    0.0000    0.8000    0.0000 C   0  0  0  0  0  0  0  0  0  0  0  0
                    1.2000    0.0000    0.0000 O   0  0  0  0  0  0  0  0  0  0  0  0
                  1  2  1  0
                  2  3  1  0
                M  END
                $$$$
                SDF,
            'carbon-dioxide' => <<<'SDF'
                Carbon dioxide
                  Workbench

                  3  2  0  0  0  0            999 V2000
                   -1.1600    0.0000    0.0000 O   0  0  0  0  0  0  0  0  0  0  0  0
                    0.0000    0.0000    0.0000 C   0  0  0  0  0  0  0  0  0  0  0  0
                    1.1600    0.0000    0.0000 O   0  0  0  0  0  0  0  0  0  0  0  0
                  1  2  2  0
                  2  3  2  0
                M  END
                $$$$
                SDF,
            default => null,
        };
    }
};
?>

<div>
    <label for="molecule">Molecule</label>
    <select id="molecule" wire:model.live.change="molecule">
        <option value="ethanol">Ethanol</option>
        <option value="carbon-dioxide">Carbon dioxide</option>
        <option value="missing">No molecule</option>
    </select>

    <livewire:molecule :sdf="$this->structure()" height="300px" />
</div>
