<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChatbotKnowledgeEntry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AiKnowledgeController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $category = (string) $request->query('category', '');
        $status = (string) $request->query('status', '');

        $entries = ChatbotKnowledgeEntry::query()
            ->with('updatedBy')
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(fn ($q) => $q
                    ->where('title', 'like', $like)
                    ->orWhere('content', 'like', $like)
                    ->orWhere('keywords', 'like', $like));
            })
            ->when(array_key_exists($category, ChatbotKnowledgeEntry::CATEGORIES), fn ($q) => $q->where('category', $category))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderByDesc('priority')
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.ai.knowledge.index', [
            'entries' => $entries,
            'categories' => ChatbotKnowledgeEntry::CATEGORIES,
            'activeCount' => ChatbotKnowledgeEntry::query()->active()->count(),
            'totalCount' => ChatbotKnowledgeEntry::query()->count(),
            'filters' => [
                'q' => $search,
                'category' => $category,
                'status' => $status,
            ],
        ]);
    }

    public function create(): View
    {
        return view('admin.ai.knowledge.form', [
            'entry' => new ChatbotKnowledgeEntry(['category' => 'umum', 'priority' => 0, 'is_active' => true]),
            'categories' => ChatbotKnowledgeEntry::CATEGORIES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['updated_by'] = $request->user()?->id;

        ChatbotKnowledgeEntry::create($data);

        return redirect()->route('admin.ai.knowledge.index')->with('success', 'Entri knowledge berhasil ditambahkan.');
    }

    public function edit(ChatbotKnowledgeEntry $entry): View
    {
        return view('admin.ai.knowledge.form', [
            'entry' => $entry,
            'categories' => ChatbotKnowledgeEntry::CATEGORIES,
        ]);
    }

    public function update(Request $request, ChatbotKnowledgeEntry $entry): RedirectResponse
    {
        $data = $this->validated($request);
        $data['updated_by'] = $request->user()?->id;

        $entry->update($data);

        return redirect()->route('admin.ai.knowledge.index')->with('success', 'Entri knowledge berhasil diperbarui.');
    }

    public function destroy(ChatbotKnowledgeEntry $entry): RedirectResponse
    {
        $entry->delete();

        return redirect()->route('admin.ai.knowledge.index')->with('success', 'Entri knowledge berhasil dihapus.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'category' => ['required', 'in:'.implode(',', array_keys(ChatbotKnowledgeEntry::CATEGORIES))],
            'content' => ['required', 'string', 'max:4000'],
            'keywords' => ['nullable', 'string', 'max:255'],
            'priority' => ['nullable', 'integer', 'min:-100', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        return [
            'title' => trim($data['title']),
            'category' => $data['category'],
            'content' => trim($data['content']),
            'keywords' => trim((string) ($data['keywords'] ?? '')) ?: null,
            'priority' => (int) ($data['priority'] ?? 0),
            'is_active' => (bool) ($data['is_active'] ?? false),
        ];
    }
}
