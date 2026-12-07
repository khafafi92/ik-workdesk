<?php

namespace App\Filament\GlobalSearch;

use App\Services\ModuleAccessService;
use Filament\Facades\Filament;
use Filament\GlobalSearch\GlobalSearchResults;
use Filament\GlobalSearch\Providers\Contracts\GlobalSearchProvider;
use Filament\Resources\Resource;

class ContextualGlobalSearchProvider implements GlobalSearchProvider
{
    public function getResults(string $query): ?GlobalSearchResults
    {
        $results = GlobalSearchResults::make();
        $modules = app(ModuleAccessService::class);
        $currentResource = $this->resolveCurrentResource();
        $resources = $currentResource === null
            ? collect(Filament::getResources())->sortBy(fn (string $resource): int => $resource::getGlobalSearchSort() ?? 0)
            : collect([$currentResource]);

        foreach ($resources as $resource) {
            if (! $modules->isNavigationGroupEnabled($resource::getNavigationGroup()) || ! $resource::canGloballySearch()) {
                continue;
            }

            $resourceResults = $resource::getGlobalSearchResults($query);
            if ($resourceResults->isNotEmpty()) {
                $results->category($resource::getPluralModelLabel(), $resourceResults);
            }
        }

        return $results;
    }

    /**
     * Resolve the open Filament resource from the page URL. During a Livewire
     * search request, the original page URL is available through the referer.
     *
     * @return class-string<\Filament\Resources\Resource> | null
     */
    private function resolveCurrentResource(): ?string
    {
        $panel = Filament::getCurrentOrDefaultPanel();
        $paths = [request()->path()];
        $refererPath = parse_url((string) request()->headers->get('referer'), PHP_URL_PATH);

        if (is_string($refererPath) && $refererPath !== '') {
            $paths[] = trim($refererPath, '/');
        }

        $resourcePaths = collect(Filament::getResources())
            ->mapWithKeys(fn (string $resource): array => [
                $resource => trim($panel->getPath().'/'.$resource::getSlug($panel), '/'),
            ])
            ->sortByDesc(fn (string $path): int => strlen($path));

        foreach ($paths as $path) {
            $path = trim($path, '/');

            foreach ($resourcePaths as $resource => $resourcePath) {
                if ($path === $resourcePath || str_starts_with($path, $resourcePath.'/')) {
                    return $resource;
                }
            }
        }

        return null;
    }
}
