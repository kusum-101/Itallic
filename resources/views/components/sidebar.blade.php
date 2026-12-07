@php
  /*
   * The sidebar menu. Each section (MASTERS, VOUCHERS, ...) has a list of links.
   * A link:      ['label', 'icon', 'url', 'add' => url of its "Add" page (optional, shows a + next to it)]
   * A sub-menu:  ['label', 'icon', 'children' => [links]]
   * To add a page to the sidebar, add one line here.
   */

  // Sales from other companies on this software waiting for this company's OK, and accepted ones the seller
  // moved to another customer (the voucher here may need deleting)
  $incomingCount = \App\Models\InterCompanyEntry::where('to_company_id', session('company_id'))->where('status', 'Pending')->count()
      + \App\Http\Controllers\Voucher\IncomingPurchaseController::withdrawnQuery(session('company_id'))->count();

  $menu = [
      'Masters' => [
          ['label' => 'Company Setting', 'icon' => 'settings', 'url' => route('company-setting')],
          ['label' => 'Account Master', 'icon' => 'book-open', 'children' => [
              ['label' => 'Chart of Accounts', 'icon' => 'layers', 'url' => route('chart-of-accounts')],
              ['label' => 'List Group',  'icon' => 'folder',    'url' => route('groups.index'),  'add' => route('groups.create')],
              ['label' => 'List Ledger', 'icon' => 'book-open', 'url' => route('ledgers.index'), 'add' => route('ledgers.create')],
          ]],
          ['label' => 'Inventory Master', 'icon' => 'boxes', 'children' => [
              ['label' => 'Stock Group',    'icon' => 'layers',     'url' => route('stock-groups.index'),     'add' => route('stock-groups.create')],
              ['label' => 'Stock Category', 'icon' => 'tags',       'url' => route('stock-categories.index'), 'add' => route('stock-categories.create')],
              ['label' => 'Item',           'icon' => 'boxes',      'url' => route('items.index'),            'add' => route('items.create')],
              ['label' => 'Unit',           'icon' => 'scale',      'url' => route('units.index'),            'add' => route('units.create')],
              ['label' => 'Godown',         'icon' => 'building-2', 'url' => route('godowns.index'),          'add' => route('godowns.create')],
          ]],
          ['label' => 'Terms & Conditions', 'icon' => 'check-check', 'url' => route('terms.index'), 'add' => route('terms.create')],
          ['label' => 'User Master', 'icon' => 'user-cog', 'children' => [
              ['label' => 'Users',      'icon' => 'users',       'url' => route('users.index'), 'add' => route('users.create')],
              ['label' => 'Department', 'icon' => 'users-round', 'url' => route('departments.index'), 'add' => route('departments.create')],
              ['label' => 'Position',   'icon' => 'user',        'url' => route('positions.index'),   'add' => route('positions.create')],
          ]],
      ],
      'Vouchers' => [
          ['label' => 'Account Vouchers', 'icon' => 'receipt', 'children' => [
              ['label' => 'Payment Register',     'icon' => 'credit-card', 'url' => route('payment-register'),  'add' => route('payment')],
              ['label' => 'Purchase Register',    'icon' => 'boxes',       'url' => route('purchase-register'), 'add' => route('purchase')],
              ['label' => 'Incoming Vouchers' . ($incomingCount ? " ($incomingCount)" : ''), 'icon' => 'inbox', 'url' => route('incoming-purchases')],
              ['label' => 'Contra Register',      'icon' => 'repeat',      'url' => route('contra-register'),   'add' => route('contra')],
              ['label' => 'Receipt Register',     'icon' => 'receipt',     'url' => route('receipt-register'),  'add' => route('receipt')],
              ['label' => 'Journal Register',     'icon' => 'book-open',   'url' => route('journal-register'),  'add' => route('journal')],
              ['label' => 'Sales Register',       'icon' => 'chart-line',  'url' => route('sales-register'),    'add' => route('sales')],
              ['label' => 'Credit Note Register', 'icon' => 'scroll-text', 'url' => route('credit-note-register')],
              ['label' => 'Cheque Register',      'icon' => 'banknote',    'url' => route('cheque-register')],
          ]],
          ['label' => 'Inventory Vouchers', 'icon' => 'layers', 'children' => [
              ['label' => 'Material Inward',  'icon' => 'download',     'url' => route('material-inward-register'), 'add' => route('material-inward')],
              ['label' => 'Material Outward', 'icon' => 'upload',       'url' => route('material-outward-register'), 'add' => route('material-outward')],
              ['label' => 'Godown Transfer',  'icon' => 'repeat',       'url' => route('godown-transfer-register'), 'add' => route('godown-transfer')],
              ['label' => 'Physical Stock',   'icon' => 'square-check', 'url' => route('physical-stock')],
          ]],
          ['label' => 'Commercial Vouchers', 'icon' => 'file-text', 'children' => [
              ['label' => 'Purchase Order', 'icon' => 'file-text',   'url' => route('purchase-orders.index'), 'add' => route('purchase-orders.create')],
              ['label' => 'Work Order',     'icon' => 'wrench',      'url' => route('work-orders.index'), 'add' => route('work-orders.create')],
              ['label' => 'Rate Card',      'icon' => 'credit-card', 'url' => route('rate-cards.index'), 'add' => route('rate-cards.create')],
              ['label' => 'Quotation',      'icon' => 'scroll-text', 'url' => route('quotations.index'), 'add' => route('quotations.create')],
              ['label' => 'Sales Order',    'icon' => 'file-spreadsheet', 'url' => route('sales-orders.index'), 'add' => route('sales-orders.create')],
          ]],
      ],
      'Reports' => [
          ['label' => 'Day Book',            'icon' => 'calendar',           'url' => route('day-book')],
          ['label' => 'Balance Sheet',       'icon' => 'scale',              'url' => route('balance-sheet')],
          ['label' => 'Group Report',        'icon' => 'folder',             'url' => route('group-report')],
          ['label' => 'Profit & Loss A/c',   'icon' => 'trending-up',        'url' => route('profit-loss')],
          ['label' => 'Ledger Summary',      'icon' => 'chart-column',       'url' => route('ledger-summary')],
          ['label' => 'Stock Summary',       'icon' => 'layers',             'url' => route('stock-summary')],
          ['label' => 'All Vouchers',        'icon' => 'scroll-text',        'url' => route('all-vouchers')],
          ['label' => 'Gst Sale',            'icon' => 'dollar-sign',        'url' => route('gst-sale')],
          ['label' => 'Payment Due Details', 'icon' => 'wallet',             'url' => route('payment-due')],
          ['label' => 'Leave Summary',       'icon' => 'calendar',           'url' => route('leave-summary')],
      ],
      'HR' => [
          ['label' => 'Daily Reports', 'icon' => 'file-text', 'url' => route('daily-reports')],
          ['label' => 'Attendance',    'icon' => 'users',     'url' => route('attendance')],
          ['label' => 'Leave',         'icon' => 'calendar',  'url' => route('leave')],
      ],
      // Profile, Settings, Switch Company and Logout are in the header's profile menu (the letter, top right)
  ];

  // Only the pages this user may open in this company (User Master modules, App\Support\Access):
  // a link they can't open goes, then a sub-menu or section left with no links
  // A list they can't View but can Add to (e.g. Add only for ledgers): the link opens the Add page.
  // The + goes when they can't Add.
  $allowed = function ($link) {
      $canAdd = isset($link['add']) && \App\Support\Access::allowsUrl($link['add']);

      if (!\App\Support\Access::allowsUrl($link['url'])) {
          return $canAdd ? array_merge(array_diff_key($link, ['add' => 1]), ['url' => $link['add']]) : null;
      }

      return $canAdd ? $link : array_diff_key($link, ['add' => 1]);
  };

  foreach ($menu as $section => $links) {
      foreach ($links as $i => $link) {
          if (isset($link['children'])) {
              $link['children'] = array_values(array_filter(array_map($allowed, $link['children'])));
              $links[$i] = $link['children'] ? $link : null;
          } else {
              $links[$i] = $allowed($link);
          }
      }

      $menu[$section] = array_values(array_filter($links));

      if (!$menu[$section]) {
          unset($menu[$section]);
      }
  }

  $showDashboard = \App\Support\Access::allows('dashboard');
@endphp

<aside
    id="app-sidebar"
    data-sidebar
    aria-label="Primary"
    class="fixed left-0 top-0 z-50 flex h-screen -translate-x-full flex-col border-r border-sidebar-border bg-sidebar transition-transform duration-300 lg:translate-x-0">
    <!-- Brand -->
    <div class="side-brand flex items-center justify-between gap-2 border-b border-sidebar-border px-3">
      <a href="{{ route('dashboardUser') }}" data-brand-link class="flex min-w-0 items-center gap-2">
        <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-sidebar-primary">
          <i data-lucide="building-2" class="size-4 text-sidebar-primary-foreground"></i>
        </span>
        <span data-brand-text class="flex min-w-0 flex-col leading-none">
          <span class="truncate text-sm font-bold tracking-tight text-sidebar-foreground">{{ $currentCompany->company_name ?? '' }}</span>
          <span class="text-[10px] font-medium uppercase tracking-widest text-sidebar-foreground/75">Company</span>
        </span>
      </a>
      <button data-sidebar-close class="flex size-7 items-center justify-center rounded-md text-sidebar-foreground/75 hover:bg-sidebar-accent hover:text-sidebar-foreground lg:hidden" aria-label="Close menu">
        <i data-lucide="x" class="size-4"></i>
      </button>
    </div>

    <!-- Collapse-to-rail toggle (desktop) -->
    <button data-sidebar-collapse aria-label="Collapse sidebar" aria-expanded="true" class="absolute -end-3 top-[4.5rem] z-50 hidden size-6 items-center justify-center rounded-full border border-sidebar-border bg-sidebar text-sidebar-foreground/75 shadow-sm transition-colors hover:text-sidebar-foreground lg:flex">
      <i data-lucide="chevrons-left" data-collapse-icon class="size-3.5 transition-transform"></i>
    </button>

    <!-- Nav (the side-* classes are in public/css/custom.css) -->
    <nav class="flex-1 space-y-3 overflow-y-auto px-2 py-3" data-nav>
      @if($showDashboard)
      <ul>
        @include('components.sidebar-link', ['link' => ['label' => 'Dashboard', 'icon' => 'layout-dashboard', 'url' => route('dashboardUser')]])
      </ul>
      @endif

      @foreach ($menu as $section => $links)
        <div>
          <!-- Section heading: click to hide / show its links -->
          <button type="button" data-group-toggle class="side-heading">
            <span>{{ $section }}</span>
            <i data-lucide="chevron-down" data-chevron class="size-3.5 shrink-0 transition-transform"></i>
          </button>

          <ul class="space-y-0.5">
            @foreach ($links as $link)
              @isset($link['children'])
                <!-- Sub-menu: closed, unless the open page is in it (see the script below) -->
                <li>
                  <button type="button" data-group-toggle class="side-link">
                    <i data-lucide="{{ $link['icon'] }}"></i>
                    <span class="flex-1 text-left">{{ $link['label'] }}</span>
                    <i data-lucide="chevron-down" data-chevron class="size-3.5 shrink-0 transition-transform -rotate-90"></i>
                  </button>
                  <ul class="side-sub space-y-0.5 hidden">
                    @foreach ($link['children'] as $child)
                      @include('components.sidebar-link', ['link' => $child])
                    @endforeach
                  </ul>
                </li>
              @else
                @include('components.sidebar-link', ['link' => $link])
              @endisset
            @endforeach

          </ul>
        </div>
      @endforeach
    </nav>

    <!-- Signed-in user -->
    <div class="border-t border-sidebar-border p-2">
      <a href="{{ route('profile') }}" data-user-row class="flex items-center gap-2.5 rounded-lg p-2 transition-colors hover:bg-sidebar-accent/60">
        <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-sidebar-primary/12 text-xs font-semibold text-sidebar-primary-text">{{ mb_strtoupper(mb_substr($user->name ?? '', 0, 1)) }}</span>
        <span data-user-meta class="min-w-0 flex-1 leading-tight">
          <span class="block truncate text-sm font-medium text-sidebar-foreground">{{ $user->name }}</span>
          <span class="block truncate text-xs text-sidebar-foreground/75">{{ $user->role }}</span>
        </span>
        <i data-lucide="chevron-right" data-user-meta class="size-4 shrink-0 text-sidebar-foreground/40"></i>
      </a>
    </div>
  </aside>

  <!-- Name bubble for the icons-only sidebar (filled and placed by the script below) -->
  <div id="side-tip" class="side-tip" hidden></div>

  <script>
    /*
     * Sidebar folded to icons only: pointing at an icon (or reaching it with Tab)
     * shows its name next to it. The bubble is "fixed", so the sidebar's scroll
     * area can't cut it off.
     */
    (function () {
      var tip = document.getElementById('side-tip');
      var nav = document.querySelector('[data-nav]');

      function show(e) {
        var link = e.target.closest('.side-link');
        if (!link || !document.documentElement.classList.contains('sidebar-collapsed')) return;

        var box = link.getBoundingClientRect();
        tip.textContent = link.textContent.trim();
        tip.style.left = (box.right + 10) + 'px';
        tip.style.top = (box.top + box.height / 2) + 'px';
        tip.hidden = false;
      }

      function hide() {
        tip.hidden = true;
      }

      nav.addEventListener('mouseover', show);
      nav.addEventListener('focusin', show);
      nav.addEventListener('mouseleave', hide);
      nav.addEventListener('focusout', hide);
      nav.addEventListener('scroll', hide);
      // Leaving one icon for another: mouseover of the next one moves the bubble
      nav.addEventListener('mouseout', function (e) {
        if (!e.relatedTarget || !e.relatedTarget.closest('.side-link')) hide();
      });
    })();

    /*
     * Big screens: picking a page in the sidebar folds it to icons only (the theme's own
     * "sidebar-collapsed" rail), so the page gets more width but another page can still be picked
     * from the icons. Saved the way the theme saves it (localStorage usermgmt-sidebar), so the next
     * page opens folded. The menu button at the top left of the header (data-sidebar-toggle) opens /
     * folds it again: it presses the theme's round collapse button, so its arrow stays right.
     * Small screens keep their own drawer.
     */
    (function () {
      var root = document.documentElement;
      var desktop = window.matchMedia('(min-width: 1024px)');

      // An older version hid the sidebar fully: that is not used any more
      try {
        localStorage.removeItem('usermgmt-sidebar-hidden');
      } catch (e) {}

      // The header (with the button) comes after the sidebar in layouts/app: wait for it
      document.addEventListener('DOMContentLoaded', function () {
        var toggle = document.querySelector('[data-sidebar-toggle]');
        var collapse = document.querySelector('[data-sidebar-collapse]');
        if (!toggle || !collapse) return;

        toggle.addEventListener('click', function () {
          collapse.click();
        });
      });

      // A page link (not a menu heading, which only opens / closes its list)
      document.querySelector('[data-sidebar]').addEventListener('click', function (e) {
        var link = e.target.closest('a[href]');
        if (!link || !desktop.matches || root.classList.contains('sidebar-collapsed')) return;
        // Ctrl / middle click opens a new tab: this page stays as it is
        if (e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0 || link.target === '_blank') return;

        root.classList.add('sidebar-collapsed');
        try {
          localStorage.setItem('usermgmt-sidebar', 'collapsed');
        } catch (e) {
          // Storage blocked (e.g. private window): it folds now, the next page opens open
        }
      });
    })();

    /*
     * Highlight the link of the open page, and open the sub-menu it sits in.
     * /material-inward/5/edit -> "Material Inward" (its link is /material-inward-register),
     * /items/create -> "Item" (its link is /items).
     */
    (function () {
      var path = location.pathname.replace(/\/+$/, '');
      var best = null;
      var bestLength = 0;

      document.querySelectorAll('[data-nav] a.side-link').forEach(function (link) {
        // A link with a #part is a shortcut into another page, not a page of its own
        if (link.hash) return;

        var linkPath = new URL(link.href).pathname.replace(/\/+$/, '');
        var basePath = linkPath.replace(/-register$/, '');

        [linkPath, basePath].forEach(function (candidate) {
          var matches = candidate && (path === candidate || path.indexOf(candidate + '/') === 0);

          // The longest match wins: /items/create beats /items
          if (matches && candidate.length > bestLength) {
            best = link;
            bestLength = candidate.length;
          }
        });
      });

      if (!best) return;

      best.classList.add('active');

      // Open every closed menu above the link
      var menu = best.closest('ul');
      while (menu) {
        if (menu.classList.contains('hidden')) {
          menu.classList.remove('hidden');
          var chevron = menu.previousElementSibling && menu.previousElementSibling.querySelector('[data-chevron]');
          if (chevron) chevron.classList.remove('-rotate-90');
        }
        menu = menu.parentElement.closest('ul');
      }
    })();
  </script>
