@extends('layouts.app')

{{-- Add / Edit Department or Position ($row null = Add) --}}
@section('title', ($row ? 'Edit ' : 'Add ') . $config['label'])

@section('content')

  <div class="mx-auto max-w-lg">

    <div>
      <div class="flex items-center gap-2">
        @include('components.back', ['url' => route("$type.index")])
        <h1 class="text-xl font-bold tracking-tight text-foreground">{{ $row ? 'Edit' : 'Add' }} {{ $config['label'] }}</h1>
      </div>
      <p class="mt-0.5 text-sm text-muted-foreground">
        {{ $row ? 'Renaming also renames it on the users who have it.' : 'Shown in the ' . $config['label'] . ' list of the Add User form.' }}
      </p>
    </div>

    <form action="{{ $row ? route("$type.update", $row->id) : route("$type.store") }}" method="POST" data-enter-next data-keep-draft class="mt-4 space-y-4 form-card">
      @csrf
      @if($row)
        @method('PUT')
      @endif
      <div class="form-card-head col-full">{{ $config['label'] }} Details</div>

      <div>
        <label for="name" class="block text-sm font-medium text-foreground">{{ $config['label'] }} Name <span class="text-destructive-text">*</span></label>
        <input
          type="text"
          id="name"
          name="name"
          value="{{ old('name', $row?->name) }}"
          required
          maxlength="100"
          autofocus
          placeholder="{{ $config['example'] }}"
          class="mt-1.5 h-10 w-full rounded-lg border border-input bg-background px-3 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20">
        @error('name')
          <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
        @enderror
      </div>

      <div class="form-card-foot">
        <button type="submit" class="rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">
          {{ $row ? 'Update' : 'Save' }}
        </button>
        <a href="{{ route("$type.index") }}" class="rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent">
          Cancel
        </a>
        <a href="{{ route("$type.index") }}" target="_blank" class="flex items-center gap-1.5 rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent">
          <i data-lucide="list" class="size-4"></i> List
        </a>
      </div>
    </form>

  </div>

@endsection
