{{-- Document list of a form, inside its <script>: needs a file input #documents and a list #document-list.
     Used with components/documents-field: account vouchers (voucher/form-scripts), Material Inward /
     Outward and the commercial form (Quotation, Sales / Purchase / Work Order).
     Optional, on the file input:
       data-compress   photos are made smaller in the browser before upload (JPEG, longest side 1600px)
       data-max-kb     a file still bigger than this is not added (a message says so)
       data-error      id of the element the message goes in --}}
  // Document Proof: keep every picked file in one list, so picking again adds
  // to it instead of replacing it, and each file can be removed with its cross
  (function() {
    var fileInput = document.getElementById("documents");
    var list = document.getElementById("document-list");
    var compress = fileInput.hasAttribute("data-compress");
    var maxKb = parseInt(fileInput.dataset.maxKb, 10) || 0;
    var errorBox = fileInput.dataset.error ? document.getElementById(fileInput.dataset.error) : null;
    var files = [];
    // Photos still being made smaller: the form waits for them
    var busy = 0;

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

    function showError(messages) {
      if (!errorBox) {
        if (messages.length) alert(messages.join("\n"));
        return;
      }
      errorBox.textContent = messages.join(" ");
      errorBox.hidden = !messages.length;
    }

    // A photo made smaller: longest side 1600px, JPEG at 70% quality (white behind a see-through PNG).
    // Anything else (PDF), or a photo that doesn't get smaller, stays as it is.
    function shrink(file) {
      if (!compress || !/^image\/(jpeg|png|webp)$/.test(file.type)) {
        return Promise.resolve(file);
      }

      return new Promise(function(resolve) {
        var url = URL.createObjectURL(file);
        var img = new Image();

        img.onload = function() {
          URL.revokeObjectURL(url);
          var scale = Math.min(1, 1600 / Math.max(img.width, img.height));
          var canvas = document.createElement("canvas");
          canvas.width = Math.round(img.width * scale);
          canvas.height = Math.round(img.height * scale);

          var ctx = canvas.getContext("2d");
          ctx.fillStyle = "#fff";
          ctx.fillRect(0, 0, canvas.width, canvas.height);
          ctx.drawImage(img, 0, 0, canvas.width, canvas.height);

          canvas.toBlob(function(blob) {
            if (!blob || blob.size >= file.size) {
              resolve(file);
              return;
            }
            var name = file.name.replace(/\.[^.]+$/, "") + ".jpg";
            resolve(new File([blob], name, { type: "image/jpeg", lastModified: Date.now() }));
          }, "image/jpeg", 0.7);
        };

        // Can't be read as a picture: send it as it is, the server checks it
        img.onerror = function() {
          URL.revokeObjectURL(url);
          resolve(file);
        };

        img.src = url;
      });
    }

    fileInput.addEventListener("change", function() {
      // Skip a file that is already in the list (by the name and size it was picked with)
      var picked = Array.prototype.filter.call(fileInput.files, function(file) {
        return !files.some(function(old) {
          return old.pickedAs === file.name + "|" + file.size;
        });
      });

      // Until the photos are ready the input keeps only the list we already had
      syncInput();
      busy++;
      showError([]);

      Promise.all(picked.map(shrink)).then(function(ready) {
        var messages = [];

        ready.forEach(function(file, i) {
          if (maxKb && file.size > maxKb * 1024) {
            messages.push(picked[i].name + " is " + (file.size / 1024 / 1024).toFixed(1) + " MB; each file must be " + (maxKb >= 1024 ? (maxKb / 1024) + " MB" : maxKb + " KB") + " or smaller.");
            return;
          }
          file.pickedAs = picked[i].name + "|" + picked[i].size;
          files.push(file);
        });

        busy--;
        syncInput();
        render();
        showError(messages);
      });
    });

    // Submit right after picking: wait the moment it takes to make the photos smaller
    if (fileInput.form) {
      fileInput.form.addEventListener("submit", function(e) {
        if (busy) {
          e.preventDefault();
          e.stopImmediatePropagation();
          showError(["Photos are still being prepared. Please submit again in a moment."]);
        }
      });
    }
  })();
