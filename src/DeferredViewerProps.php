<?php

namespace GeorgeBuilds\Molecule;

use GeorgeBuilds\Molecule\Components\Molecule;
use Illuminate\Http\Request;
use Livewire\Component;
use Livewire\Features\SupportNestingComponents\SupportNestingComponents;
use Livewire\Features\SupportReactiveProps\SupportReactiveProps;
use Livewire\Mechanisms\DataStore;

use function Livewire\after;
use function Livewire\before;
use function Livewire\on;

final readonly class DeferredViewerProps
{
    private const array DEFAULTS = [
        'sdf' => null,
        'pdb' => null,
        'pubchemCid' => null,
        'smiles' => null,
        'inchi' => null,
        'structureRef' => null,
        'mode' => 'interactive',
        'style' => 'stick',
        'width' => '100%',
        'height' => '400px',
    ];

    /** @param array<string, string|null> $props */
    public function __construct(public string $session, public array $props) {}

    /** @return array{session: string, props: array<string, string|null>} */
    public function toCache(): array
    {
        return ['session' => $this->session, 'props' => $this->props];
    }

    public static function fromCache(mixed $record, string $owner): ?self
    {
        if (! is_array($record) || ($record['session'] ?? null) !== $owner || ! is_array($record['props'] ?? null)) {
            return null;
        }

        $props = [];
        foreach ($record['props'] as $name => $value) {
            if (! is_string($name) || ! array_key_exists($name, self::DEFAULTS)
                || ($value !== null && (! is_string($value) || strlen($value) > MoleculeResolver::MAX_STRUCTURE_BYTES))) {
                return null;
            }

            $props[$name] = $value;
        }

        return new self($owner, $props);
    }

    public static function register(): void
    {
        // Livewire skips unmounted children in parent commits. Remember the accepted
        // props from the real server render before the isolated resume request.
        on('render.placeholder', static function (Component $component, mixed $view, array $params): void {
            if ($component instanceof Molecule) {
                app(DataStore::class)->set($component, 'moleculeDeferredMount', $params);
            }
        });

        before('pre-mount', static function (mixed $name, array $params, mixed $key, mixed $parent): void {
            if ($name === 'molecule' && $parent instanceof Component && SupportNestingComponents::hasPreviouslyRenderedChild($parent, $key)) {
                /** @var array{string, string} $child */
                $child = SupportNestingComponents::getPreviouslyRenderedChild($parent, $key);
                app(DataStore::class)->push($parent, 'moleculeDeferredChildren', $params, $child[1]);
            }
        });

        // Persist parent props only after Livewire has checked its own reactive
        // fields. A render followed by a rejected update cannot change a grant's source.
        after('dehydrate', static function (Component $component): void {
            $store = app(DataStore::class);
            $mount = $store->get($component, 'moleculeDeferredMount');
            if (is_array($mount)) {
                /** @var string $id */
                $id = $component->getId();
                self::stage($id, $mount, initial: true);
            }

            /** @var array<string, array<array-key, mixed>> $children */
            $children = $store->get($component, 'moleculeDeferredChildren', []);
            foreach ($children as $id => $params) {
                self::stage($id, $params, initial: false);
            }
        });

        before('hydrate', static function (Component $component, array $memo): void {
            if (! $component instanceof Molecule || ($memo['lazyLoaded'] ?? null) !== false) {
                return;
            }

            /** @var string $id */
            $id = $component->getId();
            if (is_array(SupportReactiveProps::$pendingChildParams) && SupportReactiveProps::hasPassedInProps($id)) {
                $props = array_intersect_key((array) SupportReactiveProps::$pendingChildParams[$id], self::DEFAULTS);
                unset(SupportReactiveProps::$pendingChildParams[$id]);
                SupportNestingComponents::setParametersToMatchingProperties($component, $props);

                return;
            }

            try {
                $pending = app(StructureTickets::class)->deferred(app(Request::class), $id);
                if ($pending !== null) {
                    // Set the trusted mount inputs before the reactive guard captures its baseline.
                    SupportNestingComponents::setParametersToMatchingProperties($component, $pending->props);
                }
            } catch (MoleculeException) {
                // The ordinary mount handles a missing session or unavailable ticket store.
            }
        });
    }

    /** @param array<array-key, mixed> $params */
    private static function stage(string $id, array $params, bool $initial): void
    {
        $props = self::DEFAULTS;
        foreach ($props as $name => $default) {
            if (! array_key_exists($name, $params)) {
                continue;
            }

            $value = $params[$name];
            $props[$name] = is_string($value) && strlen($value) <= MoleculeResolver::MAX_STRUCTURE_BYTES ? $value : ($value === null ? null : "\0");
        }

        try {
            app(StructureTickets::class)->stageDeferred(app(Request::class), $id, $props, $initial);
        } catch (MoleculeException) {
            // The placeholder can still be displayed while ticket storage is unavailable.
        }
    }
}
