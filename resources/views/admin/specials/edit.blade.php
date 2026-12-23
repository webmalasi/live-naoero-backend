@extends('layouts.admin')

@section('title', 'Edit Special - ' . $special->title)

@section('content')
<div class="max-w-7xl mx-auto space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <a href="{{ route('admin.specials.index') }}" class="text-xs font-bold text-slate-500 hover:text-navy">&larr; Back to Specials</a>
            <h1 class="text-2xl font-extrabold text-navy mt-1">Edit special: {{ $special->title }}</h1>
            <p class="text-sm text-ink-muted">Shown on the website's <a href="{{ rtrim(config('naoero.website_url', 'https://napacificbridge.info'), '/') }}/specials" target="_blank" class="underline">Specials</a> page as a post, like on Instagram.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.specials.update', $special) }}" enctype="multipart/form-data" class="space-y-6">
        @csrf
        @method('PUT')
        @include('admin.specials._form')

        <div class="sticky bottom-0 z-20 flex items-center justify-end gap-3 px-6 py-4 bg-navy rounded-2xl shadow-lg">
            <a href="{{ route('admin.specials.index') }}" class="px-5 py-2.5 text-sm font-bold text-white/80 hover:text-white">Cancel</a>
            <button type="submit" class="px-6 py-2.5 text-sm font-extrabold text-navy bg-accent hover:bg-accent-hover rounded-xl">Save post</button>
        </div>
    </form>
</div>
@endsection
