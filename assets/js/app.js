document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.pass-toggle-btn').forEach(function (button) {
        button.addEventListener('click', function () {
            var group = button.closest('.input-group');
            var input = group ? group.querySelector('input') : null;
            var icon = button.querySelector('i');
            if (!input || !icon) return;

            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            icon.classList.toggle('fa-eye', !show);
            icon.classList.toggle('fa-eye-slash', show);
        });
    });
});