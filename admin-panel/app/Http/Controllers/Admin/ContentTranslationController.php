<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContentTranslation;
use App\Services\ContentTranslator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Translations of the text the admin writes, shown to customers in their own language. */
class ContentTranslationController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $lang = (string) $request->query('lang', '');
        $show = (string) $request->query('show', 'missing');

        $rows = ContentTranslation::query()
            ->when($q !== '', fn ($w) => $w->where('source', 'like', "%{$q}%"))
            ->when($show === 'missing', fn ($w) => $w->where(function ($x) use ($lang) {
                foreach (($lang && isset(ContentTranslation::LANGUAGES[$lang])) ? [$lang] : array_keys(ContentTranslation::LANGUAGES) as $l) {
                    $x->orWhereNull($l)->orWhere($l, '');
                }
            }))
            ->orderByDesc('hits')->orderBy('source')
            ->paginate(30)->withQueryString();

        $total = ContentTranslation::count();
        $missing = ContentTranslation::query()->where(function ($x) {
            foreach (array_keys(ContentTranslation::LANGUAGES) as $l) {
                $x->orWhereNull($l)->orWhere($l, '');
            }
        })->count();

        return view('admin.content-translations.index', compact('rows', 'q', 'lang', 'show', 'total', 'missing'));
    }

    public function create()
    {
        return view('admin.content-translations.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'source' => ['required', 'string', 'max:300'],
            'hi' => ['nullable', 'string', 'max:600'], 'es' => ['nullable', 'string', 'max:600'],
            'ar' => ['nullable', 'string', 'max:600'], 'ur' => ['nullable', 'string', 'max:600'],
        ]);
        $hash = ContentTranslation::hashOf($v['source']);
        ContentTranslation::updateOrCreate(['source_hash' => $hash], ['source' => trim($v['source']), 'is_manual' => true] + collect($v)->only(array_keys(ContentTranslation::LANGUAGES))->map(fn ($t) => $t === null ? null : trim($t))->all());
        ContentTranslator::forget();

        return redirect()->route('admin.content-translations.index', ['show' => 'all'])->with('success', 'Phrase saved.');
    }

    /** Saves every row that was on the page: tr[<id>][hi|es|ar|ur]. */
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tr' => ['required', 'array'],
            'tr.*.hi' => ['nullable', 'string', 'max:600'], 'tr.*.es' => ['nullable', 'string', 'max:600'],
            'tr.*.ar' => ['nullable', 'string', 'max:600'], 'tr.*.ur' => ['nullable', 'string', 'max:600'],
        ]);
        $saved = 0;
        foreach ($data['tr'] as $id => $cols) {
            $row = ContentTranslation::find((int) $id);
            if (! $row) {
                continue;
            }
            $row->update(collect($cols)->only(array_keys(ContentTranslation::LANGUAGES))->map(fn ($t) => ($t === null || trim($t) === '') ? null : trim($t))->all());
            $saved++;
        }
        ContentTranslator::forget();

        return back()->with('success', "Saved {$saved} phrase(s).");
    }

    public function destroy(ContentTranslation $translation): RedirectResponse
    {
        $translation->delete();
        ContentTranslator::forget();

        return back()->with('success', 'Phrase removed. It will be collected again if the app still shows it.');
    }
}
