import './bootstrap';

document.addEventListener('DOMContentLoaded', () => {
    const menuButton = document.getElementById('mobile-menu-toggle');
    const mobileMenu = document.getElementById('mobile-menu');
    const menuIconOpen = document.getElementById('menu-icon-open');
    const menuIconClose = document.getElementById('menu-icon-close');

    if (menuButton && mobileMenu) {
        const setMenuOpen = (isOpen) => {
            mobileMenu.classList.toggle('hidden', !isOpen);
            menuButton.setAttribute('aria-expanded', isOpen ? 'true' : 'false');

            if (menuIconOpen && menuIconClose) {
                menuIconOpen.classList.toggle('hidden', isOpen);
                menuIconClose.classList.toggle('hidden', !isOpen);
            }
        };

        menuButton.addEventListener('click', () => {
            const isCurrentlyOpen = menuButton.getAttribute('aria-expanded') === 'true';
            setMenuOpen(!isCurrentlyOpen);
        });

        // Close the mobile menu when a section link is selected or Escape is pressed.
        mobileMenu.querySelectorAll('a').forEach((link) => {
            link.addEventListener('click', () => setMenuOpen(false));
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && menuButton.getAttribute('aria-expanded') === 'true') {
                setMenuOpen(false);
                menuButton.focus();
            }
        });
    }

    // Show an honest setup-in-progress notice for primary CTAs until onboarding routes exist.
    const setupNotice = document.getElementById('setup-notice');
    const setupButtons = document.querySelectorAll('[data-setup-cta]');

    if (setupNotice && setupButtons.length > 0) {
        setupButtons.forEach((button) => {
            button.addEventListener('click', () => {
                setupNotice.classList.remove('hidden');
                setupButtons.forEach((btn) => btn.setAttribute('aria-expanded', 'true'));
                setupNotice.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            });
        });
    }
});
