@extends('layouts.app')

@section('title', ($member ? 'Edit' : 'Add') . ' User')

@php
  // Add User ($member is null) and Edit User ($member is a user of this company, with ->pivot)
  $input = 'mt-1.5 h-10 w-full rounded-lg border border-input bg-background px-3 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20 disabled:opacity-60';
  $accessRole = old('access_role', $member?->pivot->role ?? 'user');
  // ['ledgers' => ['view', 'add'], ...] (what was ticked before a failed save, or what is saved)
  $ticked = old('permissions', $member ? \App\Support\Access::grantsOf($member->pivot->permissions) : []);
  // Someone who also works in another company keeps their own login details (only role / modules change here)
  $locked = $sharedElsewhere;
@endphp 
@section('content')

  <div class="mx-auto max-w-5xl">

    <div>
      <div class="flex items-center gap-2">
        @include('components.back', ['url' => route('users.index')])
        <h1 class="text-xl font-bold tracking-tight text-foreground">{{ $member ? 'Edit' : 'Add' }} User</h1>
      </div>
      <p class="mt-0.5 text-sm text-muted-foreground">
        {{ $member ? 'Change this user\'s details and what they can open.' : 'The user can log in with this email and password and open only this company.' }}
      </p>
    </div>

    <form action="{{ $member ? route('users.update', $member->id) : route('users.store') }}" method="POST" data-enter-next class="mt-4 form-grid form-card">
      @csrf
      @if($member)
        @method('PUT')
      @endif
      <div class="form-card-head col-full">User Details</div>

      @if($locked)
        <p class="col-full text-sm text-muted-foreground">
          This user also works in another company, so their name, email and password can only be changed by them. Here you can change their role and modules.
        </p>
      @endif

      @foreach([
        ['name', 'Name', 'text', 255, 'Full name'],
        ['mobile', 'Mobile No.', 'tel', 20, 'Mobile number'],
        ['email', 'Email (login)', 'email', 255, 'name@example.com'],
      ] as [$field, $label, $type, $max, $placeholder])
        <div>
          <label for="{{ $field }}" class="block text-sm font-medium text-foreground">{{ $label }} <span class="text-destructive-text">*</span></label>
          <input type="{{ $type }}" id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $member?->{$field}) }}"
            maxlength="{{ $max }}" placeholder="{{ $placeholder }}" class="{{ $input }}" @disabled($locked) required>
          @error($field)
            <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
          @enderror
        </div>
      @endforeach

      {{-- Department / Position: picked from their masters (User Master > Department / Position).
           The green (+) adds one in a new tab; the list fills again when this tab gets focus back. --}}
      @foreach([
        ['department', 'Department', $departments, 'departments.create', $member?->department],
        ['designation', 'Position', $positions, 'positions.create', $member?->role],
      ] as [$field, $label, $options, $addRoute, $value])
        @php
          $picked = old($field, $value);
        @endphp
        <div>
          <div class="flex items-center gap-1.5">
            <label for="{{ $field }}" class="block text-sm font-medium text-foreground">{{ $label }} <span class="text-destructive-text">*</span></label>
            @unless($locked)
              @include('components.add-new', ['route' => $addRoute, 'title' => 'Add new ' . strtolower($label)])
            @endunless
          </div>
          <select id="{{ $field }}" name="{{ $field }}" class="{{ $input }}" data-reload-on-focus @disabled($locked) required>
            <option value="">Select {{ strtolower($label) }}</option>
            @foreach($options as $option)
              <option value="{{ $option }}" @selected($picked === $option)>{{ $option }}</option>
            @endforeach
          </select>
          @if($options->isEmpty() && !$locked)
            <p class="mt-1 text-xs text-muted-foreground">No {{ strtolower($label) }} yet: add one with the green (+).</p>
          @endif
          @error($field)
            <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
          @enderror
        </div>
      @endforeach

      {{-- Password: set when adding; on Edit only the owner can change it --}}
      @if(!$locked && (!$member || \App\Support\Access::isOwner()))
        <div>
          <label for="password" class="block text-sm font-medium text-foreground">
            Password @unless($member)<span class="text-destructive-text">*</span>@endunless
          </label>
          <input type="password" id="password" name="password" minlength="8" autocomplete="new-password"
            placeholder="{{ $member ? 'Leave blank to keep the old one' : 'At least 8 characters' }}" class="{{ $input }}" @required(!$member)>
          @error('password')
            <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
          @enderror
        </div>

        <div>
          <label for="password_confirmation" class="block text-sm font-medium text-foreground">
            Confirm Password @unless($member)<span class="text-destructive-text">*</span>@endunless
          </label>
          <input type="password" id="password_confirmation" name="password_confirmation" minlength="8" autocomplete="new-password"
            placeholder="Type the password again" class="{{ $input }}" @required(!$member)>
        </div>
      @endif

      <div>
        <label for="access_role" class="block text-sm font-medium text-foreground">Role <span class="text-destructive-text">*</span></label>
        <select id="access_role" name="access_role" class="{{ $input }}" required>
          @foreach($roles as $value => $label)
            <option value="{{ $value }}" @selected($accessRole === $value)>{{ $label }}</option>
          @endforeach
        </select>
        <p class="mt-1 text-xs text-muted-foreground">Admin: every module and User Master. User: only the modules ticked below.</p>
        @error('access_role')
          <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
        @enderror
      </div>


      <!-- What a "user" may do: per module View / Add / Edit / Delete, by section.
           A report has View only. Ticking Add without View is allowed (adds, never sees the list). -->
      @php
        $actions = config('permissions.actions');
        $sections = collect(\App\Support\Access::modules())->groupBy('section', true);
      @endphp
      <div class="col-full" data-modules @if($accessRole !== 'user') hidden @endif>
        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border pt-3">
          <h2 class="text-sm font-semibold text-foreground">What this user can do</h2>
          <label class="sv-check"><input type="checkbox" data-toggle="[data-perm]"> Select all</label>
        </div>
        @error('permissions')
          <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
        @enderror

        <div class="mt-2 grid grid-cols-1 gap-3 lg:grid-cols-2">
          @foreach($sections as $section => $modules)
            @php($s = $loop->index)
            <div class="perm-card">
              <table class="perm-table">
                <thead>
                  <tr>
                    <th>
                      <label class="sv-check"><input type="checkbox" data-toggle='[data-perm][data-s="{{ $s }}"]'> {{ $section }}</label>
                    </th>
                    @foreach($actions as $action => $label)
                      <th>
                        @if($modules->contains(fn ($module) => isset($module['actions'][$action])))
                          <label class="sv-check" title="{{ $label }}: every module of {{ $section }}">
                            <input type="checkbox" data-toggle='[data-perm][data-s="{{ $s }}"][data-a="{{ $action }}"]'> {{ $label }}
                          </label>
                        @endif
                      </th>
                    @endforeach
                  </tr>
                </thead>
                <tbody>
                  @foreach($modules as $key => $module)
                    <tr>
                      <td>
                        <label class="sv-check font-normal"><input type="checkbox" data-toggle='[data-perm][data-m="{{ $key }}"]'> {{ $module['label'] }}</label>
                      </td>
                      @foreach($actions as $action => $label)
                        <td>
                          @isset($module['actions'][$action])
                            <input type="checkbox" name="permissions[{{ $key }}][]" value="{{ $action }}" aria-label="{{ $module['label'] }}: {{ $label }}"
                              data-perm data-s="{{ $s }}" data-m="{{ $key }}" data-a="{{ $action }}"
                              @checked(in_array($action, $ticked[$key] ?? []))>
                          @endisset
                        </td>
                      @endforeach
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          @endforeach
        </div>
      </div>

      <div class="form-card-foot col-full">
        <button type="submit" class="rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">
          {{ $member ? 'Update' : 'Save' }}
        </button>
        <a href="{{ route('users.index') }}" class="rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent">
          Cancel
        </a>
      </div>
    </form>

  </div>

@endsection

@push('scripts')
<script>
  (function () {
    var role = document.getElementById('access_role');
    var box = document.querySelector('[data-modules]');
    var toggles = box.querySelectorAll('[data-toggle]');

    // Modules only matter for a "user" (an admin opens everything)
    role.addEventListener('change', function () {
      box.hidden = role.value !== 'user';
    });

    // Every "toggle" box (Select all, a section, a section's column, a module's row) ticks the boxes
    // its data-toggle selector names; it shows ticked when all of them are, half-ticked when some are
    function sync() {
      toggles.forEach(function (toggle) {
        var boxes = box.querySelectorAll(toggle.dataset.toggle);
        var on = box.querySelectorAll(toggle.dataset.toggle + ':checked').length;
        toggle.checked = boxes.length > 0 && on === boxes.length;
        toggle.indeterminate = on > 0 && on < boxes.length;
      });
    }

    box.addEventListener('change', function (e) {
      if (e.target.matches('[data-toggle]')) {
        box.querySelectorAll(e.target.dataset.toggle).forEach(function (input) {
          input.checked = e.target.checked;
        });
      }
      sync();
    });

    sync();
  })();

  // A department / position added in another tab (green +): fill the dropdowns again when
  // this tab gets focus, from a fresh copy of this page, keeping what is picked
  (function () {
    var selects = document.querySelectorAll('select[data-reload-on-focus]');
    if (!selects.length) return;

    window.addEventListener('focus', function () {
      fetch(location.href, { headers: { 'X-Requested-With': 'fetch' } })
        .then(function (response) { return response.ok ? response.text() : null; })
        .then(function (html) {
          if (!html) return;
          var fresh = new DOMParser().parseFromString(html, 'text/html');
          selects.forEach(function (select) {
            var copy = fresh.getElementById(select.id);
            if (!copy) return;
            var picked = select.value;
            select.innerHTML = copy.innerHTML;
            select.value = picked;
          });
        })
        .catch(function () {});
    });
  })();
</script>
@endpush
