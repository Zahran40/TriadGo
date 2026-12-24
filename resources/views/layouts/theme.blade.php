{{-- Night mode for every page. Include it in <head>, after the Tailwind script. --}}
<meta name="color-scheme" content="light dark">
<script>
    // Runs before the first paint, so a dark page never flashes white. The button is handled here too and not in
    // site.js: that file only runs once the whole page has loaded, and a click before that was lost.
    (function () {
        const root = document.documentElement;
        const isDark = () => localStorage.getItem('darkMode') === 'enabled';
        const syncButtons = () => document.querySelectorAll('#darkModeToggle').forEach((toggle) => { toggle.checked = isDark(); });

        function apply() {
            root.classList.add('theme-switching');
            root.classList.toggle('dark', isDark());
            syncButtons();
            setTimeout(() => root.classList.remove('theme-switching'), 50);
        }

        document.addEventListener('change', (e) => {
            if (e.target.id !== 'darkModeToggle') return;
            localStorage.setItem('darkMode', e.target.checked ? 'enabled' : 'disabled');
            apply();
        });
        // A picture that cannot be loaded becomes the placeholder instead of a broken icon
        document.addEventListener('error', (e) => {
            if (e.target.tagName !== 'IMG' || e.target.dataset.failed) return;
            e.target.dataset.failed = '1';
            e.target.src = @js(asset('images/no-image.svg'));
        }, true);
        document.addEventListener('DOMContentLoaded', syncButtons);
        window.addEventListener('pageshow', apply); // "back" shows a stored copy of the page
        window.addEventListener('storage', (e) => { if (e.key === 'darkMode') apply(); }); // other tabs
        apply();
    })();

    // Without this Tailwind follows the setting of the computer instead of the button in the navbar
    if (window.tailwind) {
        tailwind.config = { darkMode: 'class' };
    }
</script>
<link rel="stylesheet" href="{{ asset('css/theme.css') }}?v={{ filemtime(public_path('css/theme.css')) }}">
<script src="{{ asset('js/site.js') }}?v={{ filemtime(public_path('js/site.js')) }}" defer></script>
