<?php

namespace GeorgeBuilds\Molecule\Tests\Support;

final class BrowserStructures
{
    public static function pdb(string $id): string
    {
        $directory = env('MOLECULE_FIXTURES');
        if (is_string($directory) && in_array($id, ['4HHB', '6VXX'], true)) {
            return (string) file_get_contents($directory.'/'.$id.'.pdb');
        }

        $element = $id === '6VXX' ? 'O' : 'N';

        return "HEADER    MOLECULE-TEST-{$id}\n"
            ."ATOM      1  {$element}   THR A   1      17.047  14.099   3.625  1.00 13.79           {$element}\n"
            ."END\n";
    }

    public static function sdf(bool $large = false): string
    {
        $sdf = <<<'SDF'
            MOLECULE-TEST-Ethanol
              Workbench

              3  2  0  0  0  0            999 V2000
               -1.2000    0.0000    0.0000 C   0  0  0  0  0  0  0  0  0  0  0  0
                0.0000    0.8000    0.0000 C   0  0  0  0  0  0  0  0  0  0  0  0
                1.2000    0.0000    0.0000 O   0  0  0  0  0  0  0  0  0  0  0  0
              1  2  1  0
              2  3  1  0
            M  END
            $$$$
            SDF;

        if ($large) {
            return substr($sdf, 0, -4).">  <TEXT>\n".str_repeat(str_repeat('X', 1023)."\n", 400)."\n$$$$\n";
        }

        return $sdf;
    }
}
