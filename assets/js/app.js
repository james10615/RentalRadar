function moveSegGlide(container, btn, instant) {
  if (!container || !btn) return;
  var glide = container.querySelector(".seg-glide");
  if (!glide) return;
  if (instant) glide.style.transition = "none";
  glide.style.width = btn.offsetWidth + "px";
  glide.style.height = btn.offsetHeight + "px";
  glide.style.borderRadius = getComputedStyle(btn).borderRadius;
  glide.style.transform =
    "translate(" + btn.offsetLeft + "px, " + btn.offsetTop + "px)";
  if (instant) {
    glide.offsetHeight;
    glide.style.transition = "";
  }
}

document.addEventListener("DOMContentLoaded", function () {
  document.querySelectorAll(".pass-toggle-btn").forEach(function (button) {
    button.addEventListener("click", function () {
      var group = button.closest(".input-group");
      var input = group ? group.querySelector("input") : null;
      var icon = button.querySelector("i");
      if (!input || !icon) return;

      var show = input.type === "password";
      input.type = show ? "text" : "password";
      icon.classList.toggle("fa-eye", !show);
      icon.classList.toggle("fa-eye-slash", show);
    });
  });

  function syncAllGlides(instant) {
    document.querySelectorAll(".seg-glide-tabs").forEach(function (container) {
      var active = container.querySelector(".active");
      if (active) moveSegGlide(container, active, instant);
    });
  }
  syncAllGlides(true);
  if (document.fonts && document.fonts.ready) {
    document.fonts.ready.then(function () {
      syncAllGlides(true);
    });
  }
  window.addEventListener("resize", function () {
    syncAllGlides(true);
  });

  document.querySelectorAll(".seg-glide-tabs").forEach(function (container) {
    container.addEventListener("click", function (e) {
      var btn = e.target.closest(".report-seg-btn, .filter-chip");
      if (!btn || !container.contains(btn)) return;
      moveSegGlide(container, btn, false);
    });
  });

  document.querySelectorAll(".smart-search-compact").forEach(function (box) {
    box.addEventListener("click", function () {
      var inp = box.querySelector(".smart-search-input");
      if (inp) inp.focus();
    });
  });

  document.querySelectorAll("[data-tab-target]").forEach(function (btn) {
    btn.addEventListener("click", function (e) {
      e.preventDefault();
      var group = btn.closest(".report-seg-tabs");
      if (group) {
        group.querySelectorAll("[data-tab-target]").forEach(function (b) {
          b.classList.toggle("active", b === btn);
          var pane = document.querySelector(b.dataset.tabTarget);
          if (pane) pane.classList.toggle("d-none", b !== btn);
        });
        moveSegGlide(group, btn, false);
      }
      if (btn.dataset.tabParam) {
        var url = new URL(window.location.href);
        url.searchParams.set("tab", btn.dataset.tabParam);
        window.history.replaceState({}, "", url);
      }
    });
  });
  initCardHighlight();
  initTableHighlightPop();
});

function initSmartTable(cfg) {
  var input = document.getElementById(cfg.inputId);
  if (!input) return;

  var scopeEl = cfg.scopeId ? document.getElementById(cfg.scopeId) : null;
  var clearBtn = document.getElementById(cfg.clearId);
  var kbdBadge = document.getElementById(cfg.kbdId);
  var activeBar = document.getElementById(cfg.activeBarId);
  var countEl = document.getElementById(cfg.countId);
  var tableWrap = document.getElementById(cfg.tableWrapId);
  var emptyState = document.getElementById(cfg.emptyStateId);
  var resetBtn = document.getElementById(cfg.resetBtnId);
  var chips = cfg.chipsId
    ? document.querySelectorAll("#" + cfg.chipsId + " .filter-chip")
    : [];
  var rows = Array.prototype.slice.call(
    document.querySelectorAll("#" + cfg.tableId + " tbody tr"),
  );
  var total = rows.length;
  var activeChip = "all";
  var placeholders = cfg.placeholders || { all: "Search..." };
  var scopeLabels = cfg.scopeLabels || { all: "All" };
  var chipLabels = cfg.chipLabels || {};

  function escapeHtml(str) {
    return str.replace(/[&<>"']/g, function (m) {
      return {
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#039;",
      }[m];
    });
  }

  function escapeRegex(str) {
    return str.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
  }

  function highlightCell(el, rawText, query) {
    if (!el) return;
    if (!query) {
      el.textContent = rawText;
      return;
    }
    var re = new RegExp("(" + escapeRegex(query) + ")", "gi");
    el.innerHTML = escapeHtml(rawText).replace(
      re,
      '<mark class="search-hl">$1</mark>',
    );
  }

  function updateUrl(q, scope) {
    var url = new URL(window.location.href);
    if (q) url.searchParams.set("search", q);
    else url.searchParams.delete("search");
    if (scope && scope !== "all") url.searchParams.set("scope", scope);
    else url.searchParams.delete("scope");
    window.history.replaceState({}, "", url);
  }

  function renderActiveBar(q, scope, chip) {
    if (!activeBar) return;
    var pills = [];
    if (q) {
      pills.push(
        '<span class="active-pill">' +
          (scopeLabels[scope] || "All") +
          ': "' +
          escapeHtml(q) +
          '" ' +
          '<button type="button" data-clear="search" aria-label="Remove search">&times;</button></span>',
      );
    }
    if (chip !== "all" && chipLabels[chip]) {
      pills.push(
        '<span class="active-pill">Filter: ' +
          chipLabels[chip] +
          " " +
          '<button type="button" data-clear="chip" aria-label="Remove filter">&times;</button></span>',
      );
    }
    if (pills.length) {
      activeBar.innerHTML =
        '<span class="text-muted fw-semibold">Active:</span>' +
        pills.join("") +
        '<button type="button" class="btn btn-link btn-sm text-decoration-none p-0 ms-auto" data-clear="all">Clear all</button>';
      activeBar.classList.remove("d-none");
    } else {
      activeBar.classList.add("d-none");
      activeBar.innerHTML = "";
    }
  }

  function filterRows() {
    var rawQ = input.value.trim();
    var q = rawQ.toLowerCase();
    var scope = scopeEl ? scopeEl.value : "all";
    var visible = 0;

    if (clearBtn) clearBtn.classList.toggle("d-none", rawQ === "");
    if (kbdBadge) kbdBadge.classList.toggle("d-none", rawQ !== "");
    input.placeholder = placeholders[scope] || placeholders.all;

    rows.forEach(function (row) {
      var chipMatch = cfg.matchChip ? cfg.matchChip(row, activeChip) : true;
      var textMatch = true;

      if (q) {
        if (scope === "all") {
          var hay = cfg.searchFields
            .map(function (f) {
              return row.dataset[f] || "";
            })
            .join(" ")
            .toLowerCase();
          textMatch = hay.indexOf(q) !== -1;
        } else {
          textMatch =
            (row.dataset[scope] || "").toLowerCase().indexOf(q) !== -1;
        }
      }

      var show = chipMatch && textMatch;
      row.style.display = show ? "" : "none";

      if (show) {
        visible++;
        cfg.searchFields.forEach(function (f) {
          var el = row.querySelector('[data-hl="' + f + '"]');
          var val = row.dataset[f] || "";
          var fallback = el ? el.dataset.fallback || "" : "";
          var shouldHl = rawQ && val && (scope === "all" || scope === f);
          highlightCell(el, val || fallback, shouldHl ? rawQ : "");
        });
      }
    });

    if (countEl)
      countEl.textContent =
        "Showing " +
        visible +
        " of " +
        total +
        " " +
        (cfg.itemLabel || "record(s)");
    if (tableWrap) tableWrap.classList.toggle("d-none", visible === 0);
    if (emptyState) {
      emptyState.classList.toggle("d-none", visible > 0);
      emptyState.classList.toggle("d-flex", visible === 0);
    }

    renderActiveBar(rawQ, scope, activeChip);
    updateUrl(rawQ, scope);
  }

  var debounceTimer;
  input.addEventListener("input", function () {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(filterRows, 80);
  });

  if (scopeEl) {
    scopeEl.addEventListener("change", function () {
      filterRows();
      input.focus();
    });
  }

  if (clearBtn) {
    clearBtn.addEventListener("click", function () {
      input.value = "";
      filterRows();
      input.focus();
    });
  }

  chips.forEach(function (chip) {
    chip.addEventListener("click", function () {
      chips.forEach(function (c) {
        c.classList.remove("active");
      });
      chip.classList.add("active");
      activeChip = chip.dataset.chip;
      filterRows();
    });
  });

  function syncChipsGlide() {
    if (!cfg.chipsId) return;
    var container = document.getElementById(cfg.chipsId);
    if (!container) return;
    var active = container.querySelector(".filter-chip.active");
    if (active) moveSegGlide(container, active, false);
  }

  if (activeBar) {
    activeBar.addEventListener("click", function (e) {
      var btn = e.target.closest("[data-clear]");
      if (!btn) return;
      var type = btn.dataset.clear;
      if (type === "search" || type === "all") input.value = "";
      if (type === "chip" || type === "all") {
        activeChip = "all";
        chips.forEach(function (c) {
          c.classList.toggle("active", c.dataset.chip === "all");
        });
        syncChipsGlide();
      }
      filterRows();
    });
  }

  if (resetBtn) {
    resetBtn.addEventListener("click", function () {
      input.value = "";
      if (scopeEl) scopeEl.value = "all";
      activeChip = "all";
      chips.forEach(function (c) {
        c.classList.toggle("active", c.dataset.chip === "all");
      });
      syncChipsGlide();
      filterRows();
    });
  }

  var form = input.closest("form");
  if (form) {
    form.addEventListener("submit", function (e) {
      e.preventDefault();
      filterRows();
    });
  }

  if (!cfg.disableShortcut) {
    document.addEventListener("keydown", function (e) {
      if (
        e.key === "/" &&
        input.offsetParent !== null &&
        !/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName) &&
        !document.querySelector(".modal.show")
      ) {
        e.preventDefault();
        input.focus();
      }
    });
  }

  var initScope = new URL(window.location.href).searchParams.get("scope");
  if (scopeEl && initScope && placeholders[initScope])
    scopeEl.value = initScope;
  filterRows();
}

function initCardHighlight(id) {
  var targets = id
    ? [document.getElementById(id)]
    : document.querySelectorAll(".card-highlight-ring");
  var scrolled = false;

  targets.forEach(function (el) {
    if (!el || !el.classList.contains("card-highlight-ring")) return;

    if (!scrolled) {
      var header = document.querySelector(".sticky-page-header");
      var headerBottom = header
        ? Math.max(0, header.getBoundingClientRect().bottom) + 16
        : 16;
      var rect = el.getBoundingClientRect();
      var fullyVisible =
        rect.top >= headerBottom && rect.bottom <= window.innerHeight;

      if (!fullyVisible) {
        var targetTop = window.scrollY + rect.top - headerBottom;
        window.scrollTo({ top: Math.max(0, targetTop), behavior: "smooth" });
      }
      scrolled = true;
    }

    el.addEventListener(
      "animationend",
      function () {
        el.classList.remove("card-highlight-ring");
      },
      { once: true },
    );

    var cleanUrl = new URL(window.location.href);
    if (cleanUrl.searchParams.has("highlight")) {
      cleanUrl.searchParams.delete("highlight");
      window.history.replaceState({}, "", cleanUrl);
    }
  });
}

function popHighlightRow(row) {
  if (!row) return;
  var touched = [];
  var el = row.parentElement;
  while (el && el !== document.body) {
    var cs = getComputedStyle(el);
    if (cs.overflowX !== "visible" || cs.overflowY !== "visible") {
      touched.push({
        el: el,
        value: el.style.getPropertyValue("overflow"),
        priority: el.style.getPropertyPriority("overflow"),
      });
      el.style.setProperty("overflow", "visible", "important");
    }
    el = el.parentElement;
  }

  row.classList.add("row-zoom-pop");
  row.addEventListener("animationend", function restore() {
    row.classList.remove("row-zoom-pop");
    touched.forEach(function (t) {
      if (t.value) {
        t.el.style.setProperty("overflow", t.value, t.priority);
      } else {
        t.el.style.removeProperty("overflow");
      }
    });
    row.removeEventListener("animationend", restore);
  });
}

function initTableHighlightPop() {
  var highlighted = document.querySelectorAll(".table-highlight-pop");
  if (!highlighted.length) return;

  highlighted.forEach(popHighlightRow);

  var url = new URL(window.location.href);
  if (url.searchParams.has("highlight")) {
    url.searchParams.delete("highlight");
    window.history.replaceState({}, "", url);
  }
}
