<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ContentPage;
use App\Models\ContentPageRevision;
use App\Models\Destination;
use App\Models\LegalDocument;
use App\Models\PageBanner;
use App\Services\Content\ContentPages;
use App\Services\Content\FeedEntries;
use App\Services\Content\PageUsage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Website and app pages (Charter, Freight, Baggage …): text, pictures,
 * cards, lists and questions, edited section by section. A save shows on the
 * website and in the app within seconds; every save can be undone from the
 * page's history.
 */
class ContentPageController extends Controller
{
    public function __construct(private readonly ContentPages $pages) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $all = ContentPage::query()->withCount('sections')->with('editor:id,name')->ordered()->get();
        $needle = mb_strtolower($search);
        $pages = $all->when($search !== '', fn ($c) => $c->filter(fn ($p) => str_contains(mb_strtolower($p->title), $needle) || str_contains($p->slug, Str::slug($search))))
            ->groupBy('group');
        $inMenu = collect(PageUsage::MENU)->flatten(1)->filter(fn ($i) => is_array($i) && $i[0] === 'page')->pluck(1)->all();
        $listsInMenu = collect(PageUsage::MENU)->flatten(1)->filter(fn ($i) => is_array($i) && $i[0] === 'list')->pluck(1)->all();

        return view('admin.content_pages.index', ['groups' => $pages, 'search' => $search, 'bySlug' => $all->keyBy('slug'), 'menu' => PageUsage::MENU,
            'otherPages' => $all->reject(fn ($p) => in_array($p->slug, $inMenu, true)),
            'otherLists' => array_diff_key(PageUsage::LIST_PAGES, array_flip($listsInMenu)), 'lists' => app(\App\Services\Content\PageUsage::class)->listsByPage(), 'listPages' => PageUsage::LIST_PAGES,
            'destinations' => Destination::query()->orderBy('sort_order')->orderBy('name')->get()]);
    }

    /** A website page that is only a list: its entries are managed here, like any other page. */
    public function listPage(string $key): View|RedirectResponse
    {
        // A list page that has since become an editable page (Services) opens there.
        if (! isset(PageUsage::LIST_PAGES[$key]) && ($editable = ContentPage::query()->where('slug', $key)->first())) {
            return redirect()->route('admin.content-pages.edit', $editable);
        }
        $page = PageUsage::LIST_PAGES[$key] ?? abort(404);
        $all = app(FeedEntries::class)->all();

        return view('admin.content_pages.list_page', [
            'title' => $page[0], 'address' => $page[1], 'holds' => $page[2],
            'feedEntries' => collect($page[3])->mapWithKeys(fn ($f) => [$f => $all[$f]])->all(),
            'all' => $all,
        ]);
    }

    public function create(): View
    {
        return view('admin.content_pages.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:120', 'regex:/^[a-z0-9-]*$/'],
            'group' => ['required', Rule::in(array_keys(ContentPage::GROUPS))],
            'path' => ['nullable', 'string', 'max:255'],
        ]);
        $slug = Str::slug(($validated['slug'] ?? null) ?: $validated['title']);
        if (ContentPage::where('slug', $slug)->exists()) {
            return back()->withInput()->withErrors(['slug' => "A page with the address {$slug} already exists."]);
        }
        $page = $this->pages->save(new ContentPage, [
            'slug' => $slug,
            'title' => $validated['title'],
            'group' => $validated['group'],
            'path' => $validated['path'] ?? null,
            'is_published' => false,
            'sections' => [['key' => 'intro', 'type' => 'text', 'heading' => $validated['title']]],
        ], $request->user()?->id, 'Created');
        ActivityLog::log('created', 'content_pages', "Created page '{$page->title}' ({$page->slug})", ['page' => $page->id]);

        return redirect()->route('admin.content-pages.edit', $page)->with('success', 'Page created. It is hidden until you publish it.');
    }

    public function edit(ContentPage $contentPage): View
    {
        $contentPage->load(['sections', 'editor:id,name']);
        $revisions = $contentPage->revisions()->with('user:id,name')->limit(ContentPages::KEEP_REVISIONS)->get(['id', 'content_page_id', 'version', 'user_id', 'note', 'created_at']);

        return view('admin.content_pages.edit', [
            'page' => $contentPage,
            'data' => $this->pages->export($contentPage),
            'revisions' => $revisions,
            'types' => ContentPages::TYPES,
            'channels' => ContentPages::CHANNELS,
            'feeds' => collect(ContentPages::FEEDS)->map(fn ($f) => $f['label'])->all(),
            'groups' => ContentPage::GROUPS,
            'imageBase' => asset('storage'),
            'banner' => $this->pages->payload($contentPage)['banner'] ?? null,
            // The page's top banner under Page Banners, switched on or off, for the "Edit banner" link.
            'bannerModel' => PageBanner::where('page_key', $contentPage->banner_key ?: $contentPage->slug)->first(),
            'icons' => ContentPages::ICONS,
            'feedEntries' => app(FeedEntries::class)->all(),
            'legalParts' => $this->legalParts($contentPage),
            'extraLists' => app(\App\Services\Content\PageUsage::class)->extraLists($contentPage->slug),
        ]);
    }

    public function update(Request $request, ContentPage $contentPage): RedirectResponse
    {
        $request->validate([
            'page_json' => ['required', 'string', 'max:2000000'],
            'legal_json' => ['nullable', 'string', 'max:4000000'],
            'version' => ['required', 'integer'],
        ]);
        if ((int) $request->input('version') !== $contentPage->version) {
            return back()->with('error', 'Someone else saved this page while you were editing it. Your changes were not saved: reload the page to see the latest version, then make your changes again.');
        }
        $data = json_decode($request->input('page_json'), true);
        if (! is_array($data) || ! isset($data['sections']) || ! is_array($data['sections'])) {
            return back()->with('error', 'The page could not be read. Nothing was saved; please try again.');
        }
        $data['slug'] = $contentPage->slug;
        $legal = json_decode((string) $request->input('legal_json'), true);
        $legalError = is_array($legal) ? $this->legalError($legal) : null;
        if ($legalError) {
            return back()->with('error', $legalError.' Nothing was saved.');
        }
        DB::transaction(function () use ($contentPage, $data, $request, $legal) {
            $this->pages->save($contentPage, $data, $request->user()?->id, Str::limit(trim((string) $request->input('note')), 200, '') ?: null);
            if (is_array($legal)) {
                $this->saveLegalParts($legal);
            }
        });
        ActivityLog::log('updated', 'content_pages', "Updated page '{$contentPage->title}' to version {$contentPage->version}", ['page' => $contentPage->id, 'version' => $contentPage->version]);

        return redirect()->route('admin.content-pages.edit', $contentPage)
            ->with('success', "Saved. The website and the app show version {$contentPage->version} within a few seconds.");
    }

    public function togglePublished(Request $request, ContentPage $contentPage): RedirectResponse
    {
        $data = $this->pages->export($contentPage);
        $data['is_published'] = ! $contentPage->is_published;
        $this->pages->save($contentPage, $data, $request->user()?->id, $data['is_published'] ? 'Published' : 'Hidden');
        ActivityLog::log('updated', 'content_pages', ($data['is_published'] ? 'Published' : 'Hid')." page '{$contentPage->title}'", ['page' => $contentPage->id]);

        return back()->with('success', $data['is_published']
            ? "'{$contentPage->title}' is published."
            : "'{$contentPage->title}' is hidden: the website and the app show their built-in text.");
    }

    public function restore(Request $request, ContentPage $contentPage, ContentPageRevision $revision): RedirectResponse
    {
        abort_unless($revision->content_page_id === $contentPage->id, 404);
        $this->pages->restore($contentPage, $revision, $request->user()?->id);
        ActivityLog::log('restored', 'content_pages', "Restored page '{$contentPage->title}' to version {$revision->version}", ['page' => $contentPage->id, 'version' => $revision->version]);

        return redirect()->route('admin.content-pages.edit', $contentPage)
            ->with('success', "Version {$revision->version} is back (saved as version {$contentPage->version}).");
    }

    /** The entries of every live list, fetched again after they were changed inside the editor. */
    public function feedEntries(): JsonResponse
    {
        return response()->json(app(FeedEntries::class)->all());
    }

    /**
     * A PDF for a document on a page (e.g. the whole Conditions of Carriage), or
     * with folder "files" one a link on a page opens (a poster, a form); returns its address.
     */
    public function uploadPdf(Request $request): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:pdf', 'max:20480'], 'folder' => ['nullable', 'in:legal,files']]);
        $forLink = $request->input('folder') === 'files';
        $path = $request->file('file')->store($forLink ? 'content/files' : 'legal', 'public');
        ActivityLog::log('uploaded', 'content_pages', 'Uploaded document PDF '.basename($path), ['path' => $path]);

        // A link on a page is followed on the website, which has its own address.
        return response()->json(['url' => $forLink ? asset('storage/'.$path) : '/storage/'.$path]);
    }

    /**
     * The legal documents shown on a page through a "feed" section, with their parts,
     * so they are edited inside the page instead of on a screen of their own.
     *
     * @return array<string, array{title: string, pdf_url: ?string, contact_email: ?string, sections: array<int, array{heading: string, content: string}>}>
     */
    private function legalParts(ContentPage $page): array
    {
        return $page->sections
            ->where('type', 'feed')
            ->pluck('feed')
            ->filter(fn ($feed) => (ContentPages::FEEDS[$feed]['collection'] ?? null) === 'legal')
            ->unique()
            ->mapWithKeys(function (string $feed) {
                $document = LegalDocument::findBySlug($feed);

                return $document ? [$feed => [
                    'title' => $document->title,
                    'pdf_url' => $document->pdf_url,
                    'contact_email' => $document->contact_email,
                    'sections' => collect($document->sections ?? [])->map(fn ($part) => [
                        'heading' => (string) ($part['heading'] ?? ''),
                        'content' => (string) ($part['content'] ?? ''),
                    ])->values()->all(),
                ]] : [];
            })
            ->all();
    }

    /** Why the legal parts sent with the page cannot be saved, if they cannot. */
    private function legalError(array $legal): ?string
    {
        foreach ($legal as $feed => $document) {
            if ((ContentPages::FEEDS[$feed]['collection'] ?? null) !== 'legal' || ! is_array($document) || ! is_array($document['sections'] ?? null)) {
                return 'The document parts could not be read.';
            }
            $email = trim((string) ($document['contact_email'] ?? ''));
            if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return "The contact email \"{$email}\" is not a valid email address.";
            }
            if (mb_strlen((string) ($document['pdf_url'] ?? '')) > 1000) {
                return 'The PDF address is too long.';
            }
        }

        return null;
    }

    /** @param  array<string, array{pdf_url?: ?string, contact_email?: ?string, sections: array<int, array{heading?: ?string, content?: ?string}>}>  $legal */
    private function saveLegalParts(array $legal): void
    {
        foreach ($legal as $feed => $document) {
            $model = LegalDocument::findBySlug($feed);
            if (! $model) {
                continue;
            }
            $sections = collect($document['sections'])
                ->map(fn ($part) => [
                    'heading' => trim((string) ($part['heading'] ?? '')),
                    'content' => rtrim((string) ($part['content'] ?? '')),
                ])
                ->filter(fn ($part) => $part['heading'] !== '' || $part['content'] !== '')
                ->values()
                ->all();
            $changes = [
                'sections' => $sections,
                'pdf_url' => trim((string) ($document['pdf_url'] ?? '')) ?: null,
                'contact_email' => trim((string) ($document['contact_email'] ?? '')) ?: null,
            ];
            $model->fill($changes);
            if ($model->isDirty()) {
                $model->save();
                ActivityLog::log('updated', 'legal_documents', "Updated Legal Document '{$model->title}' from its page");
            }
        }
    }

    /** Pictures for sections and cards; returns the stored path. */
    public function uploadImage(Request $request): JsonResponse
    {
        $request->validate(['file' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,gif,svg', 'max:8192']]);
        $path = $request->file('file')->store('content/pages', 'public');
        ActivityLog::log('uploaded', 'content_pages', 'Uploaded page image '.basename($path), ['path' => $path]);

        return response()->json(['path' => $path, 'url' => $this->pages->imageUrl($path)]);
    }
}
