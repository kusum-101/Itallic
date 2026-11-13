{{-- Scripts shared by the voucher forms (voucher.blade.php and entry-voucher.blade.php), inside their <script>:
     Document Proof list, no double save, and the draft kept in this tab. Needs a form #voucher-form,
     a file input #documents with a list #document-list, and $type / $entry. --}}
  // Document Proof: keep every picked file in one list, so picking again adds
  // to it instead of replacing it, and each file can be removed with its cross
  (function() {
    var fileInput = document.getElementById("documents");
    var list = document.getElementById("document-list");
    var files = [];

    // Put our list back into the file input, so it is what the form sends
    function syncInput() {
      var transfer = new DataTransfer();
      files.forEach(function(file) {
        transfer.items.add(file);
      });
      fileInput.files = transfer.files;
    }

    function render() {
      list.innerHTML = "";

      files.forEach(function(file, index) {
        var item = document.createElement("li");
        item.className = "flex items-center gap-2 rounded-lg border border-input bg-background px-2.5 py-1.5 text-sm text-foreground";

        var name = document.createElement("span");
        name.className = "max-w-xs truncate";
        name.textContent = file.name;
        name.title = file.name;

        var size = document.createElement("span");
        size.className = "text-xs text-muted-foreground";
        size.textContent = (file.size / 1024).toFixed(0) + " KB";

        var remove = document.createElement("button");
        remove.type = "button";
        remove.title = "Remove";
        remove.setAttribute("aria-label", "Remove " + file.name);
        remove.className = "rounded-md p-1 text-muted-foreground transition-colors hover:bg-accent hover:text-destructive-text";
        // Plain SVG cross: lucide icons are only drawn once on page load
        remove.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>';
        remove.addEventListener("click", function() {
          files.splice(index, 1);
          syncInput();
          render();
        });

        item.append(name, size, remove);
        list.appendChild(item);
      });
    }

    fileInput.addEventListener("change", function() {
      Array.prototype.forEach.call(fileInput.files, function(file) {
        // Skip a file that is already in the list
        var exists = files.some(function(old) {
          return old.name === file.name && old.size === file.size;
        });

        if (!exists) {
          files.push(file);
        }
      });

      syncInput();
      render();
    });
  })();

  // A double click on Submit must not save the voucher twice. A disabled button isn't sent,
  // so the one clicked (e.g. Save & Next) goes as a hidden field instead.
  document.getElementById("voucher-form").addEventListener("submit", function(e) {
    var form = e.target;

    if (e.submitter && e.submitter.name) {
      var clicked = document.createElement("input");
      clicked.type = "hidden";
      clicked.name = e.submitter.name;
      clicked.value = e.submitter.value;
      form.appendChild(clicked);
    }

    form.querySelectorAll('[type="submit"]').forEach(function(button) {
      button.disabled = true;
    });
  });

  // Draft: whatever is typed in the form is kept in this tab (sessionStorage),
  // so it is still there after the page is reloaded. Opening the page any other
  // way (Exit and come back, sidebar link, new tab) starts with an empty form.
  // Files can't be kept: the browser doesn't allow putting a file back into a file input.
  (function() {
    var form = document.getElementById("voucher-form");
    var key = "{{ $type }}-draft-{{ session('company_id') }}-{{ !empty($incoming) ? 'incoming-' . $incoming->id : ($entry->id ?? 'new') }}";

    // Fields that can't be kept in a draft (the automatic boxes have no name, so they are skipped anyway)
    var skip = ["_token", "_method", "documents[]", "remove_documents[]"];

    function fields() {
      return Array.prototype.filter.call(form.elements, function(el) {
        return el.name && skip.indexOf(el.name) === -1;
      });
    }

    function saveDraft() {
      var draft = {};
      fields().forEach(function(el) {
        draft[el.name] = el.value;
      });

      try {
        sessionStorage.setItem(key, JSON.stringify(draft));
      } catch (e) {
        // Storage blocked (e.g. private window): the form still works, just no draft
      }
    }

    function loadDraft() {
      var draft = null;

      try {
        draft = JSON.parse(sessionStorage.getItem(key));
      } catch (e) {
        return;
      }

      if (!draft) {
        return;
      }

      // Fill in page order, firing the same events as typing would, so the
      // balance boxes, Due Amount and Financial Year update too
      fields().forEach(function(el) {
        if (!(el.name in draft)) {
          return;
        }

        // Skip a ledger / option that no longer exists (e.g. ledger deleted)
        if (el.tagName === "SELECT" && !Array.prototype.some.call(el.options, function(option) { return option.value === draft[el.name]; })) {
          return;
        }

        el.value = draft[el.name];
        el.dispatchEvent(new Event("input"));
        el.dispatchEvent(new Event("change"));
      });
    }

    // Only a reload brings the draft back; any other visit throws it away
    var navigation = performance.getEntriesByType("navigation")[0];
    var isReload = navigation && navigation.type === "reload";

    if (!isReload) {
      try {
        sessionStorage.removeItem(key);
      } catch (e) {}
    }

    // When the form comes back from the server with an error, its own values win
    @if(!session()->hasOldInput())
      if (isReload) {
        loadDraft();
      }
    @endif

    form.addEventListener("input", saveDraft);
    form.addEventListener("change", saveDraft);
  })();
