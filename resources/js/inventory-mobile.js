// Phone helpers for inventory pages. Styles are in resources/css/inventory-mobile.css.
document.addEventListener('alpine:init', () => {
    // Folded filters: shows how many are in use so a hidden filter is never a surprise.
    Alpine.data('invFilters', () => ({
        open: false,
        used: 0,
        init() {
            setTimeout(() => this.count(), 300);
            this.$root.addEventListener('change', () => this.count());
        },
        count() {
            this.used = [...this.$root.querySelectorAll('.inv-filters > :not(.inv-search) :is(select, input)')]
                .filter((field) => field.value && !field.classList.contains('flatpickr-mobile')).length;
        },
    }));
});

// Tapping anywhere on a card opens the record, as its View link does.
document.addEventListener('click', (event) => {
    if (!window.matchMedia('(max-width: 767.98px)').matches) return;

    const row = event.target.closest('.inv-cards > tbody > tr');
    if (!row || event.target.closest('a, button, input, select, textarea, label, td[data-label="Actions"]')) return;

    row.querySelector('[data-inv-view]')?.click();
});
