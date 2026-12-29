<?php

namespace App\Http\Controllers;

use App\Services\SkillCatalog;
use Illuminate\Http\Request;

class SkillController extends Controller
{
    private function directoryData(Request $request, SkillCatalog $catalog): array
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'category' => ['nullable', 'string', 'max:80'],
            'sort' => ['nullable', 'in:popular,newest,az'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $query = $filters['q'] ?? '';
        $category = $filters['category'] ?? 'all';
        $sort = $filters['sort'] ?? 'popular';
        $page = (int) ($filters['page'] ?? 1);
        $results = $catalog->search($query, $category, $sort);
        return [
            'skills' => $results->slice(($page - 1) * 24, 24),
            'categories' => $catalog->categories(),
            'total' => $results->count(),
            'catalogTotal' => $catalog->skills()->count(),
            'remaining' => max(0, $results->count() - $page * 24),
            'query' => $query, 'category' => $category, 'sort' => $sort,
        ];
    }

    public function index(Request $request, SkillCatalog $catalog)
    {
        return view('home', $this->directoryData($request, $catalog));
    }

    public function results(Request $request, SkillCatalog $catalog)
    {
        $data = $this->directoryData($request, $catalog);
        return response()->json([
            'html' => view('partials.skill-cards', $data)->render(),
            'total' => $data['total'], 'remaining' => $data['remaining'],
        ]);
    }

    public function show(string $id, SkillCatalog $catalog)
    {
        $skill = $catalog->find($id);
        abort_unless($skill, 404);
        return view('skill', compact('skill'));
    }
}
