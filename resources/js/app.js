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

    // Dynamic social media link inputs on the business onboarding form (max 5).
    const socialContainer = document.getElementById('social-links-container');
    const addSocialButton = document.getElementById('add-social-link');

    if (socialContainer && addSocialButton) {
        const maxSocialLinks = 5;

        const updateSocialControls = () => {
            const rows = socialContainer.querySelectorAll('[data-social-row]');
            addSocialButton.disabled = rows.length >= maxSocialLinks;
            addSocialButton.classList.toggle('opacity-50', rows.length >= maxSocialLinks);
            addSocialButton.classList.toggle('cursor-not-allowed', rows.length >= maxSocialLinks);

            rows.forEach((row) => {
                const removeBtn = row.querySelector('[data-remove-social]');
                if (removeBtn) {
                    removeBtn.classList.toggle('hidden', rows.length <= 1);
                }
            });
        };

        socialContainer.addEventListener('click', (event) => {
            const removeBtn = event.target.closest('[data-remove-social]');
            if (!removeBtn) {
                return;
            }

            const rows = socialContainer.querySelectorAll('[data-social-row]');
            if (rows.length > 1) {
                removeBtn.closest('[data-social-row]')?.remove();
                updateSocialControls();
            }
        });

        addSocialButton.addEventListener('click', () => {
            const rows = socialContainer.querySelectorAll('[data-social-row]');
            if (rows.length >= maxSocialLinks) {
                return;
            }

            const row = document.createElement('div');
            row.setAttribute('data-social-row', '');
            row.className = 'flex items-center gap-2';
            row.innerHTML = `
                <input
                    type="url"
                    name="social_links[]"
                    placeholder="https://instagram.com/yourbusiness"
                    class="block w-full rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3.5 py-2.5 text-sm text-[#0F172A] shadow-xs placeholder:text-[#64748B] focus:border-[#4F46E5] focus:outline-2 focus:outline-offset-0 focus:outline-[#4F46E5]"
                >
                <button
                    type="button"
                    data-remove-social
                    class="shrink-0 rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3 py-2.5 text-xs font-semibold text-[#64748B] transition-colors hover:bg-[#F8FAFC] hover:text-[#0F172A] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                >
                    Remove
                </button>
            `;
            socialContainer.appendChild(row);
            updateSocialControls();
            row.querySelector('input')?.focus();
        });

        updateSocialControls();
    }

    const formatBytes = (bytes) => {
        if (bytes < 1024) {
            return `${bytes} B`;
        }
        if (bytes < 1024 * 1024) {
            return `${(bytes / 1024).toFixed(1)} KB`;
        }

        return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
    };

    // Selected document filenames preview.
    const documentsInput = document.getElementById('documents');
    const documentsPreview = document.getElementById('documents-preview');

    if (documentsInput && documentsPreview) {
        documentsInput.addEventListener('change', () => {
            documentsPreview.innerHTML = '';
            const files = Array.from(documentsInput.files || []);

            if (files.length === 0) {
                documentsPreview.classList.add('hidden');
                return;
            }

            documentsPreview.classList.remove('hidden');

            files.forEach((file) => {
                const item = document.createElement('li');
                item.className = 'flex items-center justify-between gap-3 rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] px-3 py-2 text-xs text-[#0F172A]';

                const nameSpan = document.createElement('span');
                nameSpan.className = 'truncate font-medium';
                nameSpan.textContent = file.name;

                const sizeSpan = document.createElement('span');
                sizeSpan.className = 'shrink-0 text-[#64748B]';
                sizeSpan.textContent = formatBytes(file.size);

                item.appendChild(nameSpan);
                item.appendChild(sizeSpan);
                documentsPreview.appendChild(item);
            });
        });
    }

    // Selected photo filenames and local thumbnail previews.
    const photosInput = document.getElementById('photos');
    const photosPreview = document.getElementById('photos-preview');
    let previewObjectUrls = [];

    if (photosInput && photosPreview) {
        photosInput.addEventListener('change', () => {
            previewObjectUrls.forEach((url) => URL.revokeObjectURL(url));
            previewObjectUrls = [];
            photosPreview.innerHTML = '';

            const files = Array.from(photosInput.files || []);
            if (files.length === 0) {
                photosPreview.classList.add('hidden');
                return;
            }

            photosPreview.classList.remove('hidden');

            files.forEach((file) => {
                const card = document.createElement('div');
                card.className = 'overflow-hidden rounded-lg border border-[#E2E8F0] bg-[#F8FAFC]';

                if (file.type.startsWith('image/')) {
                    const objectUrl = URL.createObjectURL(file);
                    previewObjectUrls.push(objectUrl);

                    const img = document.createElement('img');
                    img.src = objectUrl;
                    img.alt = file.name;
                    img.className = 'h-24 w-full object-cover';
                    card.appendChild(img);
                }

                const meta = document.createElement('div');
                meta.className = 'px-2.5 py-2 text-xs';

                const nameEl = document.createElement('p');
                nameEl.className = 'truncate font-medium text-[#0F172A]';
                nameEl.textContent = file.name;

                const sizeEl = document.createElement('p');
                sizeEl.className = 'text-[#64748B]';
                sizeEl.textContent = formatBytes(file.size);

                meta.appendChild(nameEl);
                meta.appendChild(sizeEl);
                card.appendChild(meta);
                photosPreview.appendChild(card);
            });
        });
    }

    // Show an honest loading state and prevent duplicate form clicks during website generation.
    const generateForm = document.querySelector('[data-generate-form]');
    if (generateForm) {
        generateForm.addEventListener('submit', () => {
            const submitButton = generateForm.querySelector('[data-generate-submit]');
            const loadingText = document.getElementById('generate-loading');

            if (submitButton) {
                submitButton.disabled = true;
                submitButton.classList.add('opacity-60', 'cursor-not-allowed');
                submitButton.textContent = 'Generating Website...';
            }

            if (loadingText) {
                loadingText.classList.remove('hidden');
            }
        });
    }

    // Show loading feedback and prevent duplicate submits during AI section regeneration or synchronization.
    const regenerateForm = document.querySelector('[data-regenerate-form]');
    if (regenerateForm) {
        regenerateForm.addEventListener('submit', () => {
            const submitButton = regenerateForm.querySelector('[data-regenerate-submit]');
            const loadingText = document.getElementById('regenerate-loading');

            if (submitButton) {
                submitButton.disabled = true;
                submitButton.classList.add('opacity-60', 'cursor-not-allowed');
                submitButton.textContent = 'Regenerating Section...';
            }

            if (loadingText) {
                loadingText.classList.remove('hidden');
            }
        });
    }

    const syncForm = document.querySelector('[data-sync-form]');
    if (syncForm) {
        syncForm.addEventListener('submit', () => {
            const submitButton = syncForm.querySelector('[data-sync-submit]');
            if (submitButton) {
                submitButton.disabled = true;
                submitButton.classList.add('opacity-60', 'cursor-not-allowed');
                submitButton.textContent = 'Updating Draft...';
            }
        });
    }

    // Copy public website URL to clipboard with honest error feedback if clipboard API fails.
    document.querySelectorAll('[data-copy-url]').forEach((button) => {
        button.addEventListener('click', async () => {
            const url = button.getAttribute('data-copy-url') || '';
            const statusTargetId = button.getAttribute('data-copy-status-id') || '';
            const statusEl = statusTargetId ? document.getElementById(statusTargetId) : null;

            const showStatus = (message, isError = false) => {
                if (!statusEl) {
                    return;
                }
                statusEl.textContent = message;
                statusEl.classList.remove('hidden', 'text-emerald-700', 'text-red-700');
                statusEl.classList.add(isError ? 'text-red-700' : 'text-emerald-700');
            };

            if (!url || !navigator.clipboard || typeof navigator.clipboard.writeText !== 'function') {
                showStatus('Clipboard access is unavailable here. Copy the URL shown above manually.', true);
                return;
            }

            try {
                await navigator.clipboard.writeText(url);
                showStatus('Public URL copied to clipboard.');
            } catch {
                showStatus('Could not copy automatically. Please select and copy the URL manually.', true);
            }
        });
    });

    // Prevent duplicate publish / unpublish submissions.
    document.querySelectorAll('[data-publish-form]').forEach((form) => {
        form.addEventListener('submit', () => {
            const btn = form.querySelector('[data-publish-submit]');
            if (btn) {
                btn.disabled = true;
                btn.classList.add('opacity-60', 'cursor-not-allowed');
                btn.textContent = 'Publishing...';
            }
        });
    });

    document.querySelectorAll('[data-unpublish-form]').forEach((form) => {
        form.addEventListener('submit', () => {
            const btn = form.querySelector('[data-unpublish-submit]');
            if (btn) {
                btn.disabled = true;
                btn.classList.add('opacity-60', 'cursor-not-allowed');
                btn.textContent = 'Unpublishing...';
            }
        });
    });
});
