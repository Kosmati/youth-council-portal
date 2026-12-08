/**
 * public/js/app.js
 * -----------------------------------------------------------------------------
 * Vanilla JavaScript (ES6+) for the Youth Council Portal.
 * One small file, independent modules. Each module activates only if the
 * elements it needs exist on the current page:
 *
 *   0. Translated UI strings (read from the JSON block written by footer.php)
 *   1. Instant filtering of initiative cards  (index.php)
 *   2. AJAX support/withdraw with fetch() + supporter list (index.php)
 *   3. Client-side form validation            (submit, project, login, register, users)
 *   4. Confirmation prompts for dangerous actions (delete buttons)
 *
 * NOTE: Client-side checks are a usability feature only. The server re-validates
 * everything, because JavaScript can always be bypassed.
 *
 * @author Mateusz Kostrzeński
 */
(() => {
    'use strict';

    // -------------------------------------------------------------------------
    // 0. TRANSLATED STRINGS
    // -------------------------------------------------------------------------
    // The server renders the visitor's interface language into a JSON block, so
    // every message below follows the language switcher without extra requests.
    let I18N = {};
    try {
        I18N = JSON.parse(document.getElementById('i18n-data')?.textContent ?? '{}');
    } catch {
        I18N = {};
    }

    /** Look up a string and fill {placeholders}, e.g. msg('val.min', { label: 'Title', min: 5 }). */
    const msg = (key, vars = {}) =>
        Object.entries(vars).reduce(
            (text, [name, value]) => text.replaceAll(`{${name}}`, String(value)),
            I18N[key] ?? key
        );

    // -------------------------------------------------------------------------
    // 1. INSTANT FILTERING
    // -------------------------------------------------------------------------
    const filterForm = document.getElementById('filter-form');

    if (filterForm) {
        const searchInput    = document.getElementById('filter-q');
        const categorySelect = document.getElementById('filter-category');
        const statusSelect   = document.getElementById('filter-status');
        const languageSelect = document.getElementById('filter-language');
        const cards          = Array.from(document.querySelectorAll('.card[data-id]'));
        const resultsInfo    = document.getElementById('results-info');
        const emptyState     = document.getElementById('empty-state');

        const applyFilters = () => {
            const keyword  = searchInput.value.trim().toLowerCase();
            const category = categorySelect.value;
            const status   = statusSelect.value;
            const language = languageSelect.value;
            let visible = 0;

            cards.forEach((card) => {
                const matches =
                    (category === '' || card.dataset.category === category) &&
                    (status   === '' || card.dataset.status   === status)   &&
                    (language === '' || card.dataset.language === language) &&
                    (keyword  === '' || card.dataset.search.includes(keyword));

                card.hidden = !matches;
                if (matches) visible++;
            });

            if (resultsInfo) resultsInfo.textContent = msg('results.showing', { n: visible, total: cards.length });
            if (emptyState)  emptyState.hidden = visible !== 0;
        };

        // "input" fires on every keystroke; "change" on dropdowns.
        searchInput.addEventListener('input', applyFilters);
        [categorySelect, statusSelect, languageSelect].forEach((select) =>
            select.addEventListener('change', applyFilters)
        );

        // With JavaScript the form never reloads the page; without JS the normal
        // GET submit still works (server-side filtering fallback in index.php).
        filterForm.addEventListener('submit', (event) => {
            event.preventDefault();
            applyFilters();
        });

        applyFilters();
    }

    // -------------------------------------------------------------------------
    // 2. AJAX VOTING (support / withdraw) + supporter list
    // -------------------------------------------------------------------------
    // The "voted" state is rendered by the server from the database and belongs to
    // the signed-in account. Nothing is cached in localStorage on purpose: that was
    // shared by every account in the same browser and caused wrong "voted" states.
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    /** Put a vote button into the "supported" or "not supported" look. */
    const setButtonState = (button, voted, count) => {
        button.classList.toggle('voted', voted);
        button.querySelector('.vote-label').textContent = voted ? msg('vote.supported') : msg('vote.support');
        button.querySelector('.vote-count').textContent = count;
        if (voted) {
            button.title = msg('vote.withdraw');
        } else {
            button.removeAttribute('title');
        }
    };

    /** Fill the supporter list of a <details class="voters"> (coordinator+ only). */
    const loadVoters = async (details) => {
        const body = details.querySelector('.voters-body');
        body.textContent = msg('voters.loading');
        try {
            const response = await fetch(`voters.php?initiative_id=${encodeURIComponent(details.dataset.id)}`, {
                credentials: 'same-origin',
            });
            const data = await response.json();
            body.replaceChildren();                       // clear

            if (!data.success) {
                body.textContent = data.error ?? msg('js.vote_failed');
                return;
            }
            if (data.voters.length === 0 && !data.note) {
                body.textContent = msg('voters.none');
                return;
            }
            const list = document.createElement('ul');
            list.className = 'voters-list';
            data.voters.forEach((voter) => {
                const item = document.createElement('li');
                // textContent only: usernames are user data and must never become HTML.
                const name = document.createElement('strong');
                name.textContent = voter.username;
                const meta = document.createElement('span');
                meta.textContent = ` · ${voter.role} · ${voter.voted_at}`;
                item.append(name, meta);
                list.append(item);
            });
            body.append(list);
            if (data.note) {
                const note = document.createElement('p');
                note.className = 'hint';
                note.textContent = data.note;
                body.append(note);
            }
        } catch {
            body.textContent = msg('js.network_error');
        }
    };

    // "toggle" does not bubble, so listen in the capture phase.
    document.addEventListener('toggle', (event) => {
        const details = event.target;
        if (details instanceof HTMLDetailsElement && details.classList.contains('voters') && details.open) {
            loadVoters(details);
        }
    }, true);

    // Event delegation: one listener handles every vote button (guests get a plain link instead).
    document.addEventListener('click', async (event) => {
        const button = event.target.closest('button.vote-btn');
        if (!button || button.disabled) return;

        const wantSupport = !button.classList.contains('voted');   // clicking a supported card withdraws
        const countEl     = button.querySelector('.vote-count');
        const oldCount    = Number(countEl.textContent);
        button.disabled = true;                                    // block double-clicks while the request runs

        try {
            const response = await fetch('vote.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-CSRF-Token': csrfToken,
                },
                body: new URLSearchParams({
                    initiative_id: button.dataset.id,
                    action: wantSupport ? 'support' : 'withdraw',
                }),
            });
            const data = await response.json();

            if (data.success) {
                setButtonState(button, data.voted, data.new_votes);

                // Keep the summary bar's "Community Votes" in sync with the real change.
                const totalEl = document.getElementById('stat-votes');
                if (totalEl) totalEl.textContent = Number(totalEl.textContent) + (data.new_votes - oldCount);

                // Refresh the supporter list if it is open on this card.
                const details = button.closest('.card')?.querySelector('details.voters[open]');
                if (details) loadVoters(details);
            } else if (response.status === 401) {
                window.location.href = 'login.php';                // session ended
            } else {
                alert(data.error ?? msg('js.vote_failed'));
            }
        } catch {
            alert(msg('js.network_error'));
        } finally {
            button.disabled = false;
        }
    });

    // -------------------------------------------------------------------------
    // 3. CLIENT-SIDE FORM VALIDATION
    // -------------------------------------------------------------------------
    /**
     * Fields declare their own rules with data attributes, e.g.
     *   <input name="title" data-label="Title" data-min="5" data-max="150" required>
     * Error text is written into <div data-error-for="title">.
     * Length is counted in characters (Array.from), so Japanese/Chinese text and
     * emoji are measured the same way the server's mb_strlen() measures them.
     */
    const validateField = (field) => {
        const value  = field.value.trim();
        const length = Array.from(value).length;
        const label  = field.dataset.label ?? field.name;
        const min    = Number(field.dataset.min ?? 0);
        const max    = Number(field.dataset.max ?? Infinity);
        let message = '';

        if (field.required && value === '') {
            message = msg('val.required', { label });
        } else if (length < min) {
            message = msg('val.min', { label, min });
        } else if (length > max) {
            message = msg('val.max', { label, max });
        }

        const errorBox = field.form.querySelector(`[data-error-for="${field.name}"]`);
        if (errorBox) errorBox.textContent = message;
        field.classList.toggle('is-invalid', message !== '');
        return message === '';
    };

    document.querySelectorAll('form[data-validate]').forEach((form) => {
        const fields = Array.from(form.querySelectorAll('[data-label]'));

        // Validate when the user leaves a field, and re-validate while fixing it.
        fields.forEach((field) => {
            field.addEventListener('blur', () => validateField(field));
            field.addEventListener('input', () => {
                if (field.classList.contains('is-invalid')) validateField(field);
            });
        });

        form.addEventListener('submit', (event) => {
            // Run every check (no short-circuit) so all errors appear together.
            const allValid = fields.map(validateField).every(Boolean);
            if (!allValid) {
                event.preventDefault();
                form.querySelector('.is-invalid')?.focus();
            }
        });
    });

    // -------------------------------------------------------------------------
    // 4. CONFIRMATION PROMPTS (delete buttons)
    // -------------------------------------------------------------------------
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.confirm)) event.preventDefault();
        });
    });
})();
