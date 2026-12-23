<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\DropdownOption;
use App\Models\SpecialOffer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Specials, shown on the website as posts: pictures in order (the first is
 * the cover), a formatted caption, hashtags, terms, dates and a button.
 */
class SpecialOfferController extends Controller
{
    public function index(): View
    {
        $specials = SpecialOffer::ordered()->paginate(15);

        return view('admin.specials.index', compact('specials'));
    }

    public function create(): View
    {
        return view('admin.specials.create', [
            'special' => new SpecialOffer(['is_active' => true, 'currency' => 'AUD', 'posted_at' => now(), 'button_label' => 'Book now']),
            'currencies' => DropdownOption::getGroup('currencies'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $special = SpecialOffer::create($this->data($request));

        ActivityLog::log('created', 'specials', "Created special offer '{$special->title}'");

        return redirect()->route('admin.specials.index')->with('success', "Special offer '{$special->title}' created.");
    }

    public function edit(SpecialOffer $special): View
    {
        return view('admin.specials.edit', [
            'special' => $special,
            'currencies' => DropdownOption::getGroup('currencies'),
        ]);
    }

    public function update(Request $request, SpecialOffer $special): RedirectResponse
    {
        $before = $this->ownPictures($special);
        $special->update($this->data($request, $special));

        // Pictures taken out of the post are deleted from the server.
        foreach (array_diff($before, $this->ownPictures($special)) as $path) {
            Storage::disk('public')->delete($path);
        }

        ActivityLog::log('updated', 'specials', "Updated special offer '{$special->title}'");

        return redirect()->route('admin.specials.index')->with('success', "Special offer '{$special->title}' updated.");
    }

    public function destroy(SpecialOffer $special): RedirectResponse
    {
        $title = $special->title;
        foreach ($this->ownPictures($special) as $path) {
            Storage::disk('public')->delete($path);
        }
        $special->delete();

        ActivityLog::log('deleted', 'specials', "Deleted special offer '{$title}'");

        return redirect()->route('admin.specials.index')->with('success', "Special offer '{$title}' deleted.");
    }

    /** A picture added to a post in the editor; returns its path and address. */
    public function uploadImage(Request $request): JsonResponse
    {
        $request->validate(['file' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192']]);
        $path = $request->file('file')->store('specials', 'public');
        ActivityLog::log('uploaded', 'specials', 'Uploaded special offer picture '.basename($path), ['path' => $path]);

        return response()->json(['path' => $path, 'url' => SpecialOffer::pictureUrl($path)]);
    }

    /**
     * The checked fields of the form, ready to save.
     *
     * @return array<string, mixed>
     */
    private function data(Request $request, ?SpecialOffer $special = null): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', Rule::unique('special_offers', 'slug')->ignore($special?->id)],
            'origin' => ['nullable', 'string', 'max:100'],
            'destination' => ['nullable', 'string', 'max:100'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'max:10'],
            'badge' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:2000'],
            'caption' => ['nullable', 'string', 'max:20000'],
            'hashtags' => ['nullable', 'string', 'max:1000'],
            'location' => ['nullable', 'string', 'max:150'],
            'posted_at' => ['nullable', 'date'],
            'button_label' => ['nullable', 'string', 'max:60'],
            'button_url' => ['nullable', 'string', 'max:1000'],
            'terms' => ['nullable', 'string', 'max:20000'],
            'gallery_json' => ['nullable', 'string', 'max:20000'],
            'image_file' => ['nullable', 'image', 'max:8192'],
            'image_url' => ['nullable', 'string', 'max:1000'],
            'valid_from' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer'],
        ]);

        $data = collect($validated)->except(['gallery_json', 'image_file', 'image_url'])->all();
        $data['slug'] = Str::slug($validated['slug'] ?? '' ?: $validated['title']);
        $data['currency'] = $validated['currency'] ?? 'AUD';
        $data['is_active'] = $request->boolean('is_active');
        $data['sort_order'] = (int) ($validated['sort_order'] ?? 0);
        $data['hashtags'] = $this->hashtags($validated['hashtags'] ?? null);

        $gallery = $request->has('gallery_json') ? $this->gallery($validated['gallery_json'] ?? '') : ($special?->gallery ?: array_filter([$special?->image]));
        if ($request->hasFile('image_file')) {
            $gallery[] = $request->file('image_file')->store('specials', 'public');
        } elseif (! empty($validated['image_url'])) {
            $gallery[] = $validated['image_url'];
        }
        $data['gallery'] = array_values(array_unique($gallery));
        $data['image'] = $data['gallery'][0] ?? null;

        return $data;
    }

    /**
     * The pictures in the order set in the editor: stored paths or web addresses only.
     *
     * @return list<string>
     */
    private function gallery(string $json): array
    {
        $paths = $json === '' ? [] : json_decode($json, true);
        if (! is_array($paths) || count($paths) > 20) {
            throw ValidationException::withMessages(['gallery_json' => 'The pictures could not be read (at most 20 per post).']);
        }
        foreach ($paths as $path) {
            $ok = is_string($path) && strlen($path) <= 1000
                && (Str::startsWith($path, ['https://', 'http://']) || preg_match('#^(/storage/)?specials/[A-Za-z0-9._-]+$#', $path));
            if (! $ok) {
                throw ValidationException::withMessages(['gallery_json' => 'One of the pictures is not a picture of this site or a web address.']);
            }
        }

        return array_values($paths);
    }

    /** "#Fiji, NaoeroAirlines #fiji" becomes "#Fiji #NaoeroAirlines" (no repeats). */
    private function hashtags(?string $text): ?string
    {
        $tags = collect(preg_split('/[\s,]+/u', (string) $text))
            ->map(fn ($tag) => preg_replace('/[^\p{L}\p{N}_]/u', '', $tag))
            ->filter()
            ->unique(fn ($tag) => mb_strtolower($tag))
            ->map(fn ($tag) => '#'.$tag);

        return $tags->isEmpty() ? null : $tags->implode(' ');
    }

    /**
     * Pictures of a post stored on this server.
     *
     * @return list<string>
     */
    private function ownPictures(SpecialOffer $special): array
    {
        return collect($special->gallery ?: [$special->image])
            ->filter(fn ($path) => is_string($path) && $path !== '' && ! Str::startsWith($path, ['http://', 'https://', '//']))
            ->map(fn ($path) => ltrim(Str::after($path, '/storage/'), '/'))
            ->values()
            ->all();
    }
}
