export function initializeReports() {
    document.querySelectorAll('[data-report-filters]').forEach((form) => {
        form.addEventListener('submit', () => {
            form.setAttribute('aria-busy', 'true');
            form.querySelector('[data-report-loading]').hidden = false;
        });
    });
    window.addEventListener('pageshow', () => {
        document.querySelectorAll('[data-report-filters]').forEach((form) => {
            form.removeAttribute('aria-busy');
            form.querySelector('[data-report-loading]').hidden = true;
        });
    });
}
