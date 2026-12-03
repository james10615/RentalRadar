document.addEventListener('DOMContentLoaded', function () {
    if (window.bootstrap && bootstrap.Tooltip) {
        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (element) {
            new bootstrap.Tooltip(element);
        });
    }

    var activeLink = document.querySelector('.sidebar .nav-link.active');
    if (activeLink) {
        activeLink.scrollIntoView({ block: 'center' });
    }

    var navTooltip = document.createElement('div');
    navTooltip.className = 'nav-hover-tooltip';
    document.body.appendChild(navTooltip);

    var logoutTrigger = document.getElementById('logoutTrigger');
    var logoutOverlay = document.getElementById('logoutModalOverlay');
    var logoutCancel = document.getElementById('logoutModalCancel');
    var logoutClose = document.getElementById('logoutModalClose');
    var logoutConfirm = document.getElementById('logoutModalConfirm');
    var logoutForm = document.getElementById('logoutForm');

    function openLogoutModal() {
        if (logoutOverlay) logoutOverlay.classList.add('show');
    }
    function closeLogoutModal() {
        if (logoutOverlay) logoutOverlay.classList.remove('show');
    }

    if (logoutTrigger) logoutTrigger.addEventListener('click', openLogoutModal);
    if (logoutCancel) logoutCancel.addEventListener('click', closeLogoutModal);
    if (logoutClose) logoutClose.addEventListener('click', closeLogoutModal);
    if (logoutOverlay) {
        logoutOverlay.addEventListener('click', function (e) {
            if (e.target === logoutOverlay) closeLogoutModal();
        });
    }
    if (logoutConfirm && logoutForm) {
        logoutConfirm.addEventListener('click', function () {
            logoutForm.submit();
        });
    }

    document.querySelectorAll('.sidebar .nav-link').forEach(function (link) {
        var label = link.querySelector('span:not(.badge)');
        if (!label) return;

        link.addEventListener('mouseenter', function () {
            if (!document.body.classList.contains('sidebar-collapsed')) return;
            if (link.closest('.flyout-open')) return;

            var rect = link.getBoundingClientRect();
            navTooltip.textContent = label.textContent;
            navTooltip.style.top = (rect.top + rect.height / 2) + 'px';
            navTooltip.style.left = (rect.right + 10) + 'px';
            navTooltip.style.transform = 'translateY(-50%)';
            navTooltip.classList.add('show');
        });

        link.addEventListener('mouseleave', function () {
            navTooltip.classList.remove('show');
        });
    });

    function closeCollapsedFlyouts(exceptGroup) {
        document.querySelectorAll('.nav-dropdown.flyout-open').forEach(function (openGroup) {
            if (openGroup !== exceptGroup) {
                openGroup.classList.remove('flyout-open');
                var t = openGroup.querySelector('.nav-dropdown-toggle');
                if (t) t.setAttribute('aria-expanded', 'false');
                var p = openGroup.querySelector('.nav-collapse');
                if (p) p.setAttribute('aria-hidden', 'true');
            }
        });
    }

    document.querySelectorAll('.nav-dropdown-toggle').forEach(function (btn) {
        var groupLabel = btn.querySelector('.nav-dropdown-label');

        btn.addEventListener('mouseenter', function () {
            if (!document.body.classList.contains('sidebar-collapsed') || !groupLabel) return;
            var group = btn.closest('.nav-dropdown');
            if (group && group.classList.contains('flyout-open')) return;

            var rect = btn.getBoundingClientRect();
            navTooltip.textContent = groupLabel.textContent.trim();
            navTooltip.style.top = (rect.top + rect.height / 2) + 'px';
            navTooltip.style.left = (rect.right + 10) + 'px';
            navTooltip.style.transform = 'translateY(-50%)';
            navTooltip.classList.add('show');
        });

        btn.addEventListener('mouseleave', function () {
            navTooltip.classList.remove('show');
        });

        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            var group = btn.closest('.nav-dropdown');
            if (!group) return;

            if (document.body.classList.contains('sidebar-collapsed')) {
                navTooltip.classList.remove('show');
                var panel = group.querySelector('.nav-collapse');
                var rect = btn.getBoundingClientRect();
                var willOpen = !group.classList.contains('flyout-open');

                closeCollapsedFlyouts(group);
                group.classList.toggle('flyout-open', willOpen);
                btn.setAttribute('aria-expanded', String(willOpen));
                if (panel) panel.setAttribute('aria-hidden', String(!willOpen));

                if (willOpen && panel) {
                    var panelHeight = panel.offsetHeight || 240;
                    var maxTop = window.innerHeight - panelHeight - 12;
                    var safeTop = Math.max(12, Math.min(rect.top, maxTop));
                    panel.style.top = safeTop + 'px';
                }
                return;
            }

            var isOpen = group.classList.toggle('is-open');
            btn.setAttribute('aria-expanded', String(isOpen));
            var panel2 = group.querySelector('.nav-collapse');
            if (panel2) panel2.setAttribute('aria-hidden', String(!isOpen));
        });
    });

    document.querySelectorAll('.nav-dropdown').forEach(function (group) {
        var btn = group.querySelector('.nav-dropdown-toggle');
        var panel = group.querySelector('.nav-collapse');
        var closeTimer = null;

        group.addEventListener('mouseenter', function () {
            if (!document.body.classList.contains('sidebar-collapsed')) return;
            clearTimeout(closeTimer);
            navTooltip.classList.remove('show');

            var rect = btn.getBoundingClientRect();
            closeCollapsedFlyouts(group);
            group.classList.add('flyout-open');
            btn.setAttribute('aria-expanded', 'true');
            panel.setAttribute('aria-hidden', 'false');

            var panelHeight = panel.offsetHeight || 240;
            var maxTop = window.innerHeight - panelHeight - 12;
            var safeTop = Math.max(12, Math.min(rect.top, maxTop));
            panel.style.top = safeTop + 'px';
        });

        group.addEventListener('mouseleave', function () {
            if (!document.body.classList.contains('sidebar-collapsed')) return;
            closeTimer = setTimeout(function () {
                group.classList.remove('flyout-open');
                btn.setAttribute('aria-expanded', 'false');
                panel.setAttribute('aria-hidden', 'true');
            }, 150);
        });
    });

    document.addEventListener('click', function (e) {
        if (!e.target.closest('.nav-dropdown')) {
            closeCollapsedFlyouts(null);
        }
    });

    var sidebar = document.getElementById('sidebarNav');
    var toggle = document.getElementById('sidebarToggle');
    var backdrop = document.getElementById('sidebarBackdrop');
    var collapseButton = document.getElementById('sidebarCollapse');

    function setCollapsed(collapsed) {
        document.body.classList.toggle('sidebar-collapsed', collapsed);
        collapseButton.setAttribute('aria-expanded', String(!collapsed));
        collapseButton.setAttribute(
            'aria-label',
            collapsed ? 'Expand sidebar' : 'Collapse sidebar'
        );
        collapseButton.querySelector('i').className =
            collapsed ? 'fas fa-chevron-right' : 'fas fa-chevron-left';
        localStorage.setItem('sidebarCollapsed', collapsed ? '1' : '0');
    }

    if (collapseButton) {
        setCollapsed(localStorage.getItem('sidebarCollapsed') === '1');

        collapseButton.addEventListener('click', function () {
            setCollapsed(!document.body.classList.contains('sidebar-collapsed'));
        });
    }

    function setSidebar(open) {
        if (!sidebar || !backdrop || !toggle) return;
        sidebar.classList.toggle('sidebar-open', open);
        backdrop.classList.toggle('show', open);
        document.body.classList.toggle('sidebar-is-open', open);
        toggle.setAttribute('aria-expanded', String(open));
        toggle.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');

        if (open) {
            var firstLink = sidebar.querySelector('a, button');
            if (firstLink) firstLink.focus();
        }
    }

    function closeSidebar() {
        setSidebar(false);
        if (toggle) toggle.focus();
    }

    if (toggle) {
        toggle.addEventListener('click', function () {
            setSidebar(!sidebar.classList.contains('sidebar-open'));
        });
    }

    if (backdrop) {
        backdrop.addEventListener('click', closeSidebar);
    }

    var closeButton = document.getElementById('sidebarClose');
    if (closeButton) {
        closeButton.addEventListener('click', closeSidebar);
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeCollapsedFlyouts(null);
            document.querySelectorAll('.nav-dropdown.is-open').forEach(function (g) {
                g.classList.remove('is-open');
                var t = g.querySelector('.nav-dropdown-toggle');
                if (t) t.setAttribute('aria-expanded', 'false');
            });
            if (!sidebar || !sidebar.classList.contains('sidebar-open')) return;
            closeSidebar();
            return;
        }

        if (event.key === 'Tab' && sidebar && sidebar.classList.contains('sidebar-open')) {
            var focusable = sidebar.querySelectorAll(
                'a[href], button:not([disabled]), input:not([disabled])'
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