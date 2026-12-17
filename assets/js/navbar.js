document.addEventListener("DOMContentLoaded", function () {
  if (window.bootstrap && bootstrap.Tooltip) {
    document
      .querySelectorAll('[data-bs-toggle="tooltip"]')
      .forEach(function (element) {
        new bootstrap.Tooltip(element);
      });
  }

  var isDesktop = function () {
    return window.innerWidth > 992;
  };

  var navContainer = document.querySelector(".sidebar .nav-container");
  var activeLink = document.querySelector(".sidebar .nav-link.active");
  if (navContainer && activeLink) {
    var cRect = navContainer.getBoundingClientRect();
    var lRect = activeLink.getBoundingClientRect();
    if (lRect.top < cRect.top || lRect.bottom > cRect.bottom) {
      navContainer.scrollTop +=
        lRect.top - cRect.top - cRect.height / 2 + lRect.height / 2;
    }
  }

  var navTooltip = document.createElement("div");
  navTooltip.className = "nav-hover-tooltip";
  document.body.appendChild(navTooltip);

  function showNavTooltip(el, text) {
    if (!text) return;
    var rect = el.getBoundingClientRect();
    var safeTop = Math.max(
      20,
      Math.min(rect.top + rect.height / 2, window.innerHeight - 20),
    );
    navTooltip.textContent = text;
    navTooltip.style.top = safeTop + "px";
    navTooltip.style.left = rect.right + 10 + "px";
    navTooltip.style.transform = "translateY(-50%)";
    navTooltip.classList.add("show");
  }

  function hideNavTooltip() {
    navTooltip.classList.remove("show");
  }

  var logoutTrigger = document.getElementById("logoutTrigger");
  var logoutOverlay = document.getElementById("logoutModalOverlay");
  var logoutCancel = document.getElementById("logoutModalCancel");
  var logoutClose = document.getElementById("logoutModalClose");
  var logoutConfirm = document.getElementById("logoutModalConfirm");
  var logoutForm = document.getElementById("logoutForm");

  function openLogoutModal() {
    if (!logoutOverlay) return;
    hideNavTooltip();
    logoutOverlay.classList.add("show");
    logoutOverlay.setAttribute("aria-hidden", "false");
    if (logoutCancel) logoutCancel.focus();
  }
  function closeLogoutModal() {
    if (!logoutOverlay) return;
    logoutOverlay.classList.remove("show");
    logoutOverlay.setAttribute("aria-hidden", "true");
    if (logoutTrigger) logoutTrigger.focus();
  }

  if (logoutTrigger) {
    logoutTrigger.addEventListener("click", openLogoutModal);
    logoutTrigger.addEventListener("mouseenter", function () {
      if (!document.body.classList.contains("sidebar-collapsed")) return;
      showNavTooltip(
        logoutTrigger,
        logoutTrigger.dataset.navTooltip || "Log Out",
      );
    });
    logoutTrigger.addEventListener("focus", function () {
      if (!document.body.classList.contains("sidebar-collapsed")) return;
      showNavTooltip(
        logoutTrigger,
        logoutTrigger.dataset.navTooltip || "Log Out",
      );
    });
    logoutTrigger.addEventListener("mouseleave", hideNavTooltip);
    logoutTrigger.addEventListener("blur", hideNavTooltip);
  }
  if (logoutCancel) logoutCancel.addEventListener("click", closeLogoutModal);
  if (logoutClose) logoutClose.addEventListener("click", closeLogoutModal);
  if (logoutOverlay) {
    logoutOverlay.addEventListener("click", function (e) {
      if (e.target === logoutOverlay) closeLogoutModal();
    });
  }
  if (logoutConfirm && logoutForm) {
    logoutConfirm.addEventListener("click", function () {
      logoutForm.submit();
    });
  }

  document.querySelectorAll(".sidebar .nav-link").forEach(function (link) {
    var label = link.querySelector("span:not(.badge)");
    if (!label) return;

    function handleShow() {
      if (!document.body.classList.contains("sidebar-collapsed")) return;
      if (link.closest(".flyout-open")) return;
      showNavTooltip(link, label.textContent);
    }

    link.addEventListener("mouseenter", handleShow);
    link.addEventListener("focus", handleShow);
    link.addEventListener("mouseleave", hideNavTooltip);
    link.addEventListener("blur", hideNavTooltip);
  });

  function positionFlyout(group, btn, panel) {
    if (!panel || !btn) return;
    var rect = btn.getBoundingClientRect();
    var panelHeight = panel.offsetHeight || 240;
    var maxTop = window.innerHeight - panelHeight - 12;
    var safeTop = Math.max(12, Math.min(rect.top, maxTop));
    panel.style.top = safeTop + "px";
    panel.style.setProperty(
      "--arrow-top",
      Math.max(14, rect.top - safeTop + rect.height / 2 - 5) + "px",
    );
  }

  function closeCollapsedFlyouts(exceptGroup) {
    document
      .querySelectorAll(".nav-dropdown.flyout-open")
      .forEach(function (openGroup) {
        if (openGroup !== exceptGroup) {
          openGroup.classList.remove("flyout-open");
          var t = openGroup.querySelector(".nav-dropdown-toggle");
          if (t) t.setAttribute("aria-expanded", "false");
          var p = openGroup.querySelector(".nav-collapse");
          if (p) p.setAttribute("aria-hidden", "true");
        }
      });
  }

  localStorage.removeItem("sidebarOpenGroups");

  document.querySelectorAll(".nav-dropdown-toggle").forEach(function (btn) {
    btn.addEventListener("click", function (e) {
      e.stopPropagation();
      var group = btn.closest(".nav-dropdown");
      if (!group) return;

      if (document.body.classList.contains("sidebar-collapsed")) {
        hideNavTooltip();
        var panel = group.querySelector(".nav-collapse");
        var willOpen = !group.classList.contains("flyout-open");

        closeCollapsedFlyouts(group);
        group.classList.toggle("flyout-open", willOpen);
        btn.setAttribute("aria-expanded", String(willOpen));
        if (panel) panel.setAttribute("aria-hidden", String(!willOpen));
        if (willOpen) positionFlyout(group, btn, panel);
        return;
      }

      var isOpen = group.classList.toggle("is-open");
      btn.setAttribute("aria-expanded", String(isOpen));
      var panel2 = group.querySelector(".nav-collapse");
      if (panel2) panel2.setAttribute("aria-hidden", String(!isOpen));

      if (isOpen) {
        document
          .querySelectorAll(".nav-dropdown.is-open")
          .forEach(function (other) {
            if (other === group) return;
            if (other.querySelector(".nav-dropdown-toggle.has-active")) return;
            other.classList.remove("is-open");
            var otherBtn = other.querySelector(".nav-dropdown-toggle");
            var otherPanel = other.querySelector(".nav-collapse");
            if (otherBtn) otherBtn.setAttribute("aria-expanded", "false");
            if (otherPanel) otherPanel.setAttribute("aria-hidden", "true");
          });
      }
    });
  });

  document.querySelectorAll(".nav-dropdown").forEach(function (group) {
    var btn = group.querySelector(".nav-dropdown-toggle");
    var panel = group.querySelector(".nav-collapse");
    var closeTimer = null;

    function openFlyout() {
      if (!document.body.classList.contains("sidebar-collapsed")) return;
      clearTimeout(closeTimer);
      hideNavTooltip();
      closeCollapsedFlyouts(group);
      group.classList.add("flyout-open");
      if (btn) btn.setAttribute("aria-expanded", "true");
      if (panel) panel.setAttribute("aria-hidden", "false");
      positionFlyout(group, btn, panel);
    }

    function scheduleCloseFlyout() {
      if (!document.body.classList.contains("sidebar-collapsed")) return;
      closeTimer = setTimeout(function () {
        group.classList.remove("flyout-open");
        if (btn) btn.setAttribute("aria-expanded", "false");
        if (panel) panel.setAttribute("aria-hidden", "true");
      }, 150);
    }

    group.addEventListener("mouseenter", openFlyout);
    group.addEventListener("mouseleave", scheduleCloseFlyout);
    group.addEventListener("focusin", openFlyout);
    group.addEventListener("focusout", function (e) {
      if (!group.contains(e.relatedTarget)) {
        scheduleCloseFlyout();
      }
    });
  });

  document.addEventListener("click", function (e) {
    if (!e.target.closest(".nav-dropdown")) {
      closeCollapsedFlyouts(null);
    }
  });

  var sidebar = document.getElementById("sidebarNav");
  var toggle = document.getElementById("sidebarToggle");
  var backdrop = document.getElementById("sidebarBackdrop");
  var collapseButton = document.getElementById("sidebarCollapse");

  function syncDropdownAriaForCollapse(collapsed) {
    document.querySelectorAll(".nav-dropdown").forEach(function (group) {
      var btn = group.querySelector(".nav-dropdown-toggle");
      var panel = group.querySelector(".nav-collapse");
      if (collapsed) {
        group.classList.remove("flyout-open");
        if (btn) btn.setAttribute("aria-expanded", "false");
        if (panel) panel.setAttribute("aria-hidden", "true");
      } else {
        var isOpen = group.classList.contains("is-open");
        if (btn) btn.setAttribute("aria-expanded", String(isOpen));
        if (panel) panel.setAttribute("aria-hidden", String(!isOpen));
      }
    });
  }

  function setCollapsed(collapsed) {
    var apply = isDesktop() && collapsed;
    document.body.classList.toggle("sidebar-collapsed", apply);
    if (collapseButton) {
      collapseButton.setAttribute("aria-expanded", String(!apply));
      collapseButton.setAttribute("data-label", apply ? "Expand" : "Collapse");
      collapseButton.setAttribute(
        "aria-label",
        apply ? "Expand sidebar" : "Collapse sidebar",
      );
      collapseButton.querySelector("i").className = apply
        ? "fas fa-chevron-right"
        : "fas fa-chevron-left";
    }
    syncDropdownAriaForCollapse(apply);
    if (isDesktop()) {
      localStorage.setItem("sidebarCollapsed", collapsed ? "1" : "0");
    }
  }

  if (collapseButton) {
    setCollapsed(localStorage.getItem("sidebarCollapsed") === "1");

    collapseButton.addEventListener("click", function () {
      hideNavTooltip();
      setCollapsed(!document.body.classList.contains("sidebar-collapsed"));
    });
    collapseButton.addEventListener("mouseenter", function () {
      if (!document.body.classList.contains("sidebar-collapsed")) return;
      showNavTooltip(
        collapseButton,
        collapseButton.getAttribute("data-label") || "Expand",
      );
    });
    collapseButton.addEventListener("focus", function () {
      if (!document.body.classList.contains("sidebar-collapsed")) return;
      showNavTooltip(
        collapseButton,
        collapseButton.getAttribute("data-label") || "Expand",
      );
    });
    collapseButton.addEventListener("mouseleave", hideNavTooltip);
    collapseButton.addEventListener("blur", hideNavTooltip);
  }

  function setSidebar(open) {
    if (!sidebar || !backdrop || !toggle) return;
    sidebar.classList.toggle("sidebar-open", open);
    backdrop.classList.toggle("show", open);
    document.body.classList.toggle("sidebar-is-open", open);
    toggle.setAttribute("aria-expanded", String(open));
    toggle.setAttribute("aria-label", open ? "Close menu" : "Open menu");

    if (open) {
      var firstLink = sidebar.querySelector("a, button");
      if (firstLink) firstLink.focus();
    }
  }

  function closeSidebar() {
    setSidebar(false);
    if (toggle) toggle.focus();
  }

  if (toggle) {
    toggle.addEventListener("click", function () {
      setSidebar(!sidebar.classList.contains("sidebar-open"));
    });
  }

  if (backdrop) {
    backdrop.addEventListener("click", closeSidebar);
  }

  var closeButton = document.getElementById("sidebarClose");
  if (closeButton) {
    closeButton.addEventListener("click", closeSidebar);
  }

  if (sidebar) {
    sidebar.querySelectorAll(".nav-link").forEach(function (link) {
      link.addEventListener("click", function () {
        if (!isDesktop() && sidebar.classList.contains("sidebar-open")) {
          setSidebar(false);
        }
      });
    });
  }

  window.addEventListener("resize", function () {
    hideNavTooltip();
    if (isDesktop()) {
      if (sidebar && sidebar.classList.contains("sidebar-open")) {
        setSidebar(false);
      }
      setCollapsed(localStorage.getItem("sidebarCollapsed") === "1");
    } else {
      closeCollapsedFlyouts(null);
      document.body.classList.remove("sidebar-collapsed");
      syncDropdownAriaForCollapse(false);
    }
  });

  document.addEventListener("keydown", function (event) {
    if (event.key === "Escape") {
      if (logoutOverlay && logoutOverlay.classList.contains("show")) {
        closeLogoutModal();
        return;
      }
      closeCollapsedFlyouts(null);
      document.querySelectorAll(".nav-dropdown.is-open").forEach(function (g) {
        g.classList.remove("is-open");
        var t = g.querySelector(".nav-dropdown-toggle");
        if (t) t.setAttribute("aria-expanded", "false");
        var p = g.querySelector(".nav-collapse");
        if (p) p.setAttribute("aria-hidden", "true");
      });
      if (!sidebar || !sidebar.classList.contains("sidebar-open")) return;
      closeSidebar();
      return;
    }

    if (
      event.key === "Tab" &&
      sidebar &&
      sidebar.classList.contains("sidebar-open")
    ) {
      var focusable = sidebar.querySelectorAll(
        "a[href], button:not([disabled]), input:not([disabled])",
      );

      if (!focusable.length) return;

      var first = focusable[0];
      var last = focusable[focusable.length - 1];

      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    }
  });
});
