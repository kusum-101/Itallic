@extends('layouts.app')

@section('title', 'Users')

@section('content')

  <!-- Page heading -->
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div>
      <div class="flex items-center gap-2">
        @include('components.back', ['url' => route('dashboardUser')])
        <h1 class="text-xl font-bold tracking-tight text-foreground">Users</h1>
      </div>
      <p class="mt-0.5 text-sm text-muted-foreground">Users of {{ $company->company_name }} · Total : {{ $members->count() }}</p>
    </div>
  </div>

  @if(session('success'))
  <div class="mt-4 rounded-lg border border-border px-4 py-3" style="background: color-mix(in oklch, var(--success) 10%, transparent)">
    <p class="text-sm text-success-text">{{ session('success') }}</p>
  </div>
  @endif

  <!-- Search: name, email or mobile -->
  <form action="{{ route('users.index') }}" method="GET" class="mt-4 flex flex-nowrap items-center gap-2 overflow-x-auto list-toolbar">
    <input
      type="text"
      name="search"
      value="{{ request('search') }}"
      placeholder="Name, email or mobile"
      class="h-10 w-56 shrink-0 rounded-lg border border-input bg-background px-3 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20">

    <button type="submit" class="h-10 shrink-0 rounded-lg bg-primary px-4 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">
      Search
    </button>
    <a href="{{ route('users.index') }}" class="flex h-10 shrink-0 items-center rounded-lg border border-input px-4 text-sm font-medium text-foreground transition-colors hover:bg-accent">
      Reset
    </a>
    <a href="{{ route('users.create') }}" class="flex h-10 shrink-0 items-center gap-1.5 rounded-lg bg-primary px-4 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">
      <i data-lucide="plus" class="size-4"></i> Add
    </a>
  </form>

  <!-- Users table -->
  <div class="list-table overflow-x-auto">
    <table class="chart-table w-full text-sm">

      <thead class="border-b border-border bg-muted/40 text-xs uppercase text-muted-foreground">
        <tr>
          <th class="px-4 py-3 text-start font-semibold">S.No.</th>
          <th class="px-4 py-3 text-start font-semibold">Name</th>
          <th class="px-4 py-3 text-start font-semibold">Email / Mobile</th>
          <th class="px-4 py-3 text-start font-semibold">Department</th>
          <th class="px-4 py-3 text-start font-semibold">Role</th>
          <th class="px-4 py-3 text-start font-semibold">Modules</th>
          <th class="px-4 py-3 text-end font-semibold">Actions</th>
        </tr>
      </thead>

      <tbody class="divide-y divide-border">

        @forelse($members as $member)
        @php
          $role = $member->pivot->role;
          // "Ledgers (Customer / Vendor): Add, Edit", one per line
          $actionLabels = config('permissions.actions');
          $modules = collect(\App\Support\Access::grantsOf($member->pivot->permissions))
              ->filter(fn ($actions, $key) => isset($moduleLabels[$key]))
              ->map(fn ($actions, $key) => $moduleLabels[$key] . ': '
                  . collect($actions)->map(fn ($action) => $actionLabels[$action] ?? $action)->implode(', '));
          // The owner can't be changed, nobody changes themselves, an admin only changes users
          $canChange = $role !== 'owner'
              && $member->id != session('user_id')
              && ($role === 'user' || \App\Support\Access::isOwner());
        @endphp
        <tr>
          <td class="px-4 py-3 text-muted-foreground">{{ $loop->iteration }}</td>
          <td class="px-4 py-3">
            <span class="font-medium text-foreground">{{ $member->name }}</span>
            @if($member->id == session('user_id'))
              <span class="text-xs text-muted-foreground">(you)</span>
            @endif
            <span class="block text-xs text-muted-foreground">{{ $member->role }}</span>
          </td>
          <td class="px-4 py-3 text-muted-foreground">
            {{ $member->email }}
            <span class="block text-xs">{{ $member->mobile }}</span>
          </td>
          <td class="px-4 py-3 text-muted-foreground">{{ $member->department }}</td>
          <td class="px-4 py-3">
            <span class="rounded-md px-2 py-0.5 text-xs font-medium {{ $role === 'user' ? 'text-muted-foreground' : 'text-primary' }}" style="background: color-mix(in oklch, var(--primary) {{ $role === 'user' ? '6' : '12' }}%, transparent)">
              {{ ucfirst($role) }}
            </span>
          </td>
          <td class="px-4 py-3 text-muted-foreground">
            @if($role === 'user')
              @forelse($modules as $line)
                <span class="block text-xs">{{ $line }}</span>
              @empty
                —
              @endforelse
            @else
              All modules
            @endif
          </td>

          <td class="px-4 py-3">
            @if($canChange)
            <div class="flex justify-end" data-action-menu>
              <button type="button" data-action-menu-toggle aria-haspopup="menu" aria-expanded="false" aria-label="Actions" class="action-menu-toggle">
                <i data-lucide="sliders-horizontal" class="size-4"></i>
              </button>
              <div data-action-menu-panel role="menu" class="fixed z-50 hidden min-w-48 rounded-lg border border-border bg-popover p-1 text-popover-foreground shadow-lg">
                <a role="menuitem" href="{{ route('users.edit', $member->id) }}" class="flex items-center gap-2 rounded-md px-3 py-2 text-sm transition-colors hover:bg-accent">
                  <i data-lucide="pencil" class="size-4"></i> Edit
                </a>
                @if(in_array($member->id, $passwordChangeable))
                <button type="button" role="menuitem"
                  data-password-user
                  data-url="{{ route('users.password', $member->id) }}"
                  data-id="{{ $member->id }}"
                  data-name="{{ $member->name }}"
                  class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-left text-sm transition-colors hover:bg-accent">
                  <i data-lucide="key-round" class="size-4"></i> Change Password
                </button>
                @endif
                <button type="button" role="menuitem"
                  data-delete-user
                  data-url="{{ route('users.destroy', $member->id) }}"
                  data-name="{{ $member->name }}"
                  class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-left text-sm text-destructive-text transition-colors hover:bg-accent">
                  <i data-lucide="user-minus" class="size-4"></i> Remove
                </button>
              </div>
            </div>
            @endif
          </td>
        </tr>
        @empty
        <tr>
          <td colspan="7" class="px-4 py-8 text-center text-muted-foreground">No users found.</td>
        </tr>
        @endforelse

      </tbody>
    </table>
  </div>

  <!-- Remove warning popup -->
  <div id="delete-user-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 p-4" role="dialog" aria-modal="true" aria-labelledby="delete-user-title">
    <form id="delete-user-form" method="POST" class="w-full max-w-md rounded-xl border border-border bg-card p-6 text-foreground shadow-lg">
      @csrf
      @method('DELETE')

      <div class="flex items-start gap-3">
        <div class="flex size-10 shrink-0 items-center justify-center rounded-full text-destructive-text" style="background: color-mix(in oklch, var(--destructive) 12%, transparent)">
          <i data-lucide="triangle-alert" class="size-5"></i>
        </div>
        <div>
          <h2 id="delete-user-title" class="text-lg font-semibold">Remove User?</h2>
          <p class="mt-1 text-sm text-muted-foreground">
            <span id="delete-user-name" class="font-medium text-foreground"></span> will no longer be able to open {{ $company->company_name }}.
          </p>
        </div>
      </div>

      <div class="mt-6 flex justify-end gap-2">
        <button type="button" data-delete-user-cancel class="h-10 rounded-lg border border-input bg-background px-4 text-sm font-medium transition-colors hover:bg-accent">
          Cancel
        </button>
        <button type="submit" class="h-10 rounded-lg bg-destructive px-4 text-sm font-medium text-white">
          Remove
        </button>
      </div>
    </form>
  </div>

  <!-- Change Password popup (owner only) -->
  @if($passwordChangeable)
  @php
    $pwInput = 'mt-1.5 h-10 w-full rounded-lg border border-input bg-background px-3 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20';
    // After a failed save the popup opens again for the same user
    $pwFailed = $errors->password->any() ? $members->firstWhere('id', old('password_user_id')) : null;
  @endphp
  <div id="password-user-modal" class="fixed inset-0 z-50 {{ $pwFailed ? 'flex' : 'hidden' }} items-center justify-center bg-black/50 p-4" role="dialog" aria-modal="true" aria-labelledby="password-user-title">
    <form id="password-user-form" method="POST" action="{{ $pwFailed ? route('users.password', $pwFailed->id) : '' }}" class="w-full max-w-md rounded-xl border border-border bg-card p-6 text-foreground shadow-lg">
      @csrf
      @method('PUT')
      <input type="hidden" name="password_user_id" id="password-user-id" value="{{ $pwFailed?->id }}">

      <div class="flex items-start gap-3">
        <div class="flex size-10 shrink-0 items-center justify-center rounded-full text-primary" style="background: color-mix(in oklch, var(--primary) 12%, transparent)">
          <i data-lucide="key-round" class="size-5"></i>
        </div>
        <div>
          <h2 id="password-user-title" class="text-lg font-semibold">Change Password</h2>
          <p class="mt-1 text-sm text-muted-foreground">
            New password for <span id="password-user-name" class="font-medium text-foreground">{{ $pwFailed?->name }}</span>.
          </p>
        </div>
      </div>

      <div class="mt-5 space-y-4">
        <div>
          <label for="new-password" class="block text-sm font-medium text-foreground">New Password <span class="text-destructive-text">*</span></label>
          <input type="password" id="new-password" name="password" minlength="8" required autocomplete="new-password" placeholder="At least 8 characters" class="{{ $pwInput }}">
          @error('password', 'password')
            <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
          @enderror
        </div>
        <div>
          <label for="new-password-confirmation" class="block text-sm font-medium text-foreground">Confirm Password <span class="text-destructive-text">*</span></label>
          <input type="password" id="new-password-confirmation" name="password_confirmation" minlength="8" required autocomplete="new-password" placeholder="Type the password again" class="{{ $pwInput }}">
        </div>
      </div>

      <div class="mt-6 flex justify-end gap-2">
        <button type="button" data-password-user-cancel class="h-10 rounded-lg border border-input bg-background px-4 text-sm font-medium transition-colors hover:bg-accent">
          Cancel
        </button>
        <button type="submit" class="h-10 rounded-lg bg-primary px-4 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">
          Change Password
        </button>
      </div>
    </form>
  </div>
  @endif

@endsection

@push('scripts')
<script>
  (function() {
    var modal = document.getElementById("password-user-modal");
    if (!modal) return;
    var form = document.getElementById("password-user-form");
    var nameEl = document.getElementById("password-user-name");
    var idEl = document.getElementById("password-user-id");

    function closeModal() {
      modal.classList.add("hidden");
      modal.classList.remove("flex");
    }

    document.addEventListener("click", function(e) {
      var btn = e.target.closest("[data-password-user]");
      if (btn) {
        document.dispatchEvent(new KeyboardEvent("keydown", { key: "Escape" }));
        form.reset();
        form.querySelectorAll(".text-destructive-text.text-sm.mt-1").forEach(function(el) { el.remove(); });
        form.action = btn.dataset.url;
        idEl.value = btn.dataset.id;
        nameEl.textContent = btn.dataset.name;
        modal.classList.remove("hidden");
        modal.classList.add("flex");
        document.getElementById("new-password").focus();
        return;
      }
      if (e.target.closest("[data-password-user-cancel]") || e.target === modal) closeModal();
    });

    document.addEventListener("keydown", function(e) {
      if (e.key === "Escape") closeModal();
    });
  })();
</script>
<script>
  (function() {
    var modal = document.getElementById("delete-user-modal");
    var form = document.getElementById("delete-user-form");
    var nameEl = document.getElementById("delete-user-name");

    function closeModal() {
      modal.classList.add("hidden");
      modal.classList.remove("flex");
    }

    document.addEventListener("click", function(e) {
      var btn = e.target.closest("[data-delete-user]");
      if (btn) {
        document.dispatchEvent(new KeyboardEvent("keydown", { key: "Escape" }));
        form.action = btn.dataset.url;
        nameEl.textContent = btn.dataset.name;
        modal.classList.remove("hidden");
        modal.classList.add("flex");
        return;
      }
      if (e.target.closest("[data-delete-user-cancel]") || e.target === modal) closeModal();
    });

    document.addEventListener("keydown", function(e) {
      if (e.key === "Escape") closeModal();
    });
  })();
</script>
@endpush
