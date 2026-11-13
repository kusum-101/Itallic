@extends('layouts.app')

@section('title', ($term ? 'Edit' : 'Add') . ' Term')

@section('content')

  {{-- Add Term ($term is null) and Edit Term ($term is the saved one) --}}
  <div class="mx-auto max-w-lg">

    <div>
      <div class="flex items-center gap-2">
        @include('components.back', ['url' => route('terms.index')])
        <h1 class="text-xl font-bold tracking-tight text-foreground">{{ $term ? 'Edit' : 'Add' }} Term</h1>
      </div>
      <p class="mt-0.5 text-sm text-muted-foreground">{{ $term ? 'Update this term.' : 'A term & condition that quotations can carry.' }}</p>
    </div>

    {{-- data-enter-next (layouts/app): Enter moves to the next field instead of saving --}}
    <form action="{{ $term ? route('terms.update', $term->id) : route('terms.store') }}" method="POST" data-enter-next data-keep-draft class="mt-4 space-y-4 form-card">
      @csrf
      @if($term)
        @method('PUT')
      @endif
      <div class="form-card-head col-full">Term Details</div>

      <div>
        <label for="title" class="block text-sm font-medium text-foreground">Title <span class="text-destructive-text">*</span></label>
        <input
          type="text"
          id="title"
          name="title"
          value="{{ old('title', $term?->title) }}"
          required
          maxlength="100"
          placeholder="e.g. Tax"
          class="mt-1.5 h-10 w-full rounded-lg border border-input bg-background px-3 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20">
        @error('title')
          <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
        @enderror
      </div>

      <div>
        <label for="description" class="block text-sm font-medium text-foreground">Term <span class="text-destructive-text">*</span></label>
        <textarea
          id="description"
          name="description"
          rows="4"
          required
          maxlength="1000"
          placeholder="e.g. GST Extra"
          class="mt-1.5 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20">{{ old('description', $term?->description) }}</textarea>
        <p class="mt-1 text-xs text-muted-foreground">Shown on the quotation as "Title - Term".</p>
        @error('description')
          <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
        @enderror
      </div>

      <div class="form-card-foot">
        <button type="submit" class="rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">
          {{ $term ? 'Update' : 'Save' }}
        </button>
        <a href="{{ route('terms.index') }}" class="rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent">
          Cancel
        </a>
        {{-- Opens the list in a new tab, so what is typed here is not lost --}}
        <a href="{{ route('terms.index') }}" target="_blank" class="flex items-center gap-1.5 rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent">
          <i data-lucide="list" class="size-4"></i> List
        </a>
      </div>
    </form>

  </div>

@endsection
