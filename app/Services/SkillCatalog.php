<?php

namespace App\Services;

use Illuminate\Support\Collection;

class SkillCatalog
{
    private array $catalog;

    public function __construct()
    {
        $this->catalog = json_decode(file_get_contents(resource_path('data/catalog.json')), true, flags: JSON_THROW_ON_ERROR);
        $presentation = json_decode(file_get_contents(resource_path('data/presentation.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->catalog['skills'] = array_map(fn ($skill) => array_merge($skill, [
            'featured_rank' => array_search($skill['id'], array_keys($presentation), true) === false ? 9999 : array_search($skill['id'], array_keys($presentation), true),
            'display_title' => 'ปีศาจ '.$skill['title'],
            'display_description' => $skill['description'],
        ], $presentation[$skill['id']] ?? []), $this->catalog['skills']);
    }

    public function skills(): Collection
    {
        return collect($this->catalog['skills']);
    }

    public function categories(): Collection
    {
        return collect($this->catalog['categories']);
    }

    public function find(string $id): ?array
    {
        return $this->skills()->firstWhere('id', $id);
    }

    public function search(string $query, string $category, string $sort): Collection
    {
        $query = mb_strtolower(trim($query));
        $skills = $this->skills()->filter(function ($skill) use ($query, $category) {
            $haystack = mb_strtolower(implode(' ', [$skill['title'], $skill['description'], $skill['category_label'], ...$skill['trigger']]));
            return ($category === 'all' || $skill['category'] === $category)
                && ($query === '' || str_contains($haystack, $query));
        });
        return match ($sort) {
            'az' => $skills->sortBy('title', SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'newest' => $skills->sortByDesc('is_new')->values(),
            default => $skills->sort(function ($a, $b) {
                $popular = $b['is_popular'] <=> $a['is_popular'];
                if ($popular) return $popular;
                if ($a['is_popular']) return $a['featured_rank'] <=> $b['featured_rank'];
                return strnatcasecmp($a['title'], $b['title']);
            })->values(),
        };
    }
}
