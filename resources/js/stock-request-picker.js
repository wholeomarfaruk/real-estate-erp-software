// Product autocomplete for stock requests.
// Form mode: suggests matching products while typing; free text is kept as an unlisted item.
// Link mode (onChoose given): picking a product calls onChoose(product), used to link unlisted items.
document.addEventListener('alpine:init', () => {
    Alpine.data('stockRequestProductPicker', ({ name, productId, unit, units = [], locked, allowTyped = true, onChoose = null }) => ({
        name,
        productId,
        unit,
        units,
        unitFromProduct: false, // true: unit comes from the product master, so it cannot be changed here
        locked,
        allowTyped,
        onChoose,
        results: [],
        open: false,
        loading: false,
        highlight: -1,
        timer: null,
        seq: 0,

        init() {
            this.unitFromProduct = !!(this.productId && this.unit);
        },

        // Keep the current unit selectable even if it is not in the active unit list
        get unitOptions() {
            return this.unit && !this.units.includes(this.unit) ? [this.unit, ...this.units] : this.units;
        },

        link(p) {
            this.productId = p.id;
            this.unitFromProduct = !!p.unit;
            if (p.unit) this.unit = p.unit;
        },

        get exactMatch() {
            const n = (this.name || '').trim().toLowerCase();
            return this.results.some(p => p.name.toLowerCase() === n);
        },

        get onlySimilar() {
            return !!this.results[0]?.similar;
        },

        onFocus() {
            if (this.locked) return;
            this.open = true;
            if ((this.name || '').trim() && !this.results.length) this.search();
        },

        onType() {
            // Typing breaks the link to a previously chosen product, so its unit no longer applies
            if (this.unitFromProduct) this.unit = null;
            this.unitFromProduct = false;
            this.productId = null;
            this.open = true;
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.search(), 250);
        },

        async search() {
            const term = (this.name || '').trim();
            if (!term) { this.results = []; this.loading = false; return; }

            const mySeq = ++this.seq;
            this.loading = true;
            try {
                const rows = await this.$wire.searchProducts(term);
                if (mySeq !== this.seq) return; // a newer search is running
                this.results = rows || [];
                // Similar names are only a guess: Enter must not pick one by itself
                this.highlight = this.results.length && !this.results[0].similar ? 0 : -1;

                // Form mode: auto-link when the typed text is exactly a product name
                if (this.onChoose) return;
                const exact = this.results.find(p => p.name.toLowerCase() === term.toLowerCase());
                if (exact) this.link(exact);
            } finally {
                if (mySeq === this.seq) this.loading = false;
            }
        },

        move(step) {
            if (!this.open) { this.open = true; return; }
            const n = this.results.length;
            if (!n) return;
            this.highlight = this.highlight < 0 && step < 0 ? n - 1 : (this.highlight + step + n) % n;
        },

        choose(i) {
            const p = this.results[i];
            if (!p) { if (this.allowTyped) this.useTyped(); return; }
            this.name = p.name;
            this.link(p);
            this.close();
            if (this.onChoose) this.onChoose(p);
        },

        useTyped() {
            this.productId = null;
            if (this.unitFromProduct) this.unit = null;
            this.unitFromProduct = false;
            this.close();
        },

        close() {
            this.open = false;
            this.highlight = -1;
        },

        mark(text) {
            const esc = s => s.replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
            const term = (this.name || '').trim();
            const safe = esc(text);
            if (!term) return safe;
            const re = new RegExp('(' + esc(term).replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + ')', 'ig');
            return safe.replace(re, '<mark class="bg-yellow-100 text-inherit rounded px-0.5">$1</mark>');
        },
    }));
});
