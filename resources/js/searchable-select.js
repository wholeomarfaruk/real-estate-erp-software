// Pairs with resources/views/components/searchable-select.blade.php
// The wrapped <select> stays the real field. Its own list is replaced by a panel with a search box,
// shown in the browser's top layer (popover) so tables and dialogs cannot cut it off.
const MAX_VISIBLE = 100;

document.addEventListener("alpine:init", () => {
    window.Alpine.data("searchableSelect", () => ({
        open: false,
        query: "",
        options: [],
        current: -1, // index of the chosen option in the <select>
        active: 0, // highlighted row
        cleanup: [],
        observer: null,

        init() {
            // Old browsers keep the normal dropdown
            if (!HTMLElement.prototype.showPopover) {
                this.$refs.panel.remove();
                return;
            }

            this.$root.dataset.ready = "";
            this.on(this.$root, "click", (e) => this.clicked(e));
            this.on(this.$root, "keydown", (e) => this.keyed(e));
            this.on(this.$root, "focusout", (e) => {
                if (this.open && e.relatedTarget && !this.$root.contains(e.relatedTarget)) this.close();
            });
            this.on(document, "pointerdown", (e) => {
                if (this.open && !this.$root.contains(e.target)) this.close();
            }, true);
            // The phone keyboard shrinks the screen: bring the field back instead of closing the list
            const resized = () => this.place(true);
            this.on(window, "resize", resized);
            if (window.visualViewport) this.on(window.visualViewport, "resize", resized);
            this.on(window, "scroll", (e) => this.scrolled(e), true);
            this.$watch("query", () => {
                this.active = 0;
                this.$refs.list.scrollTop = 0;
            });
        },

        destroy() {
            this.observer?.disconnect();
            this.cleanup.forEach((off) => off());
        },

        on(target, event, handler, options) {
            target.addEventListener(event, handler, options);
            this.cleanup.push(() => target.removeEventListener(event, handler, options));
        },

        scrolled(e) {
            if (!this.open || this.$refs.panel.contains(e.target)) return;
            // Scrolled out of sight inside a table or dialog
            if (e.target instanceof Element && e.target.contains(this.$root)) {
                const area = e.target.getBoundingClientRect();
                const box = this.select().getBoundingClientRect();
                if (box.right < area.left || box.left > area.right || box.bottom < area.top || box.top > area.bottom) return this.close();
            }
            this.place();
        },

        // Looked up every time: Livewire may replace the element
        select() {
            return this.$root.querySelector("select");
        },

        get filtered() {
            const words = this.query.toLowerCase().split(/\s+/).filter(Boolean);
            if (!words.length) return this.options;
            return this.options.filter((o) => o.value !== "" && words.every((word) => o.text.includes(word)));
        },

        get visible() {
            return this.filtered.slice(0, MAX_VISIBLE);
        },

        clicked(e) {
            if (this.$refs.panel.contains(e.target)) return;
            const box = this.select().getBoundingClientRect();
            const inside = e.clientX >= box.left && e.clientX <= box.right && e.clientY >= box.top && e.clientY <= box.bottom;
            if (inside) this.open ? this.close() : this.show();
        },

        keyed(e) {
            if (this.open) {
                if (e.key === "Escape") {
                    e.preventDefault();
                    e.stopPropagation(); // keep the dialog around it open
                    this.close(true);
                }
                return;
            }
            if (e.target !== this.select() || e.ctrlKey || e.metaKey || (e.altKey && e.key !== "ArrowDown")) return;
            const typed = e.key.length === 1 && e.key !== " ";
            if (!typed && !["Enter", " ", "ArrowDown", "ArrowUp"].includes(e.key)) return;
            e.preventDefault();
            this.show(typed ? e.key : "");
        },

        show(query = "") {
            const select = this.select();
            if (select.matches(":disabled")) return;

            this.read(select);
            this.query = query;
            this.open = true;
            this.$refs.panel.showPopover();
            this.place();
            // Livewire may change the options while the list is open
            this.observer = new MutationObserver(() => this.read(this.select()));
            this.observer.observe(select, { childList: true, subtree: true, characterData: true });

            this.$nextTick(() => {
                this.active = query ? 0 : Math.max(0, this.visible.findIndex((o) => o.index === this.current));
                this.$nextTick(() => this.reveal());
                // On a phone the list comes first; the keyboard opens when the search box is tapped
                if (query || !window.matchMedia("(pointer: coarse)").matches) this.$refs.search.focus();
            });
        },

        read(select) {
            this.options = [...select.options]
                .map((option, index) => {
                    const label = option.textContent.replace(/\s+/g, " ").trim();
                    const group = option.parentElement.tagName === "OPTGROUP" ? option.parentElement.label : "";
                    return { index, value: option.value, label, group, text: `${label} ${group}`.toLowerCase(), disabled: option.disabled };
                })
                .filter((option) => !select.options[option.index].hidden);
            this.current = select.selectedIndex;
        },

        close(refocus = false) {
            if (!this.open) return;
            this.open = false;
            this.observer?.disconnect();
            this.query = "";
            if (this.$refs.panel.matches(":popover-open")) this.$refs.panel.hidePopover();
            if (refocus && !window.matchMedia("(pointer: coarse)").matches) this.select()?.focus();
        },

        place(keepInView = false) {
            if (!this.open) return;
            const view = window.visualViewport;
            const top = view?.offsetTop ?? 0;
            const bottom = top + (view?.height ?? window.innerHeight);
            const hidden = (box) => box.bottom < top || box.top > bottom;

            let box = this.select()?.getBoundingClientRect();
            if (keepInView && box && hidden(box)) {
                this.select().scrollIntoView({ block: "center" });
                box = this.select().getBoundingClientRect();
            }
            if (!box || !box.width || hidden(box)) return this.close();

            const panel = this.$refs.panel;
            const width = Math.min(Math.max(box.width, 240), window.innerWidth - 16);
            const below = bottom - box.bottom;
            const above = box.top - top;
            const up = below < 310 && above > below;
            this.$refs.list.style.maxHeight = `${Math.min(240, Math.max(100, (up ? above : below) - 70))}px`;
            Object.assign(panel.style, {
                width: `${width}px`,
                left: `${Math.max(8, Math.min(box.left, window.innerWidth - width - 8))}px`,
                top: up ? "auto" : `${box.bottom + 4}px`,
                bottom: up ? `${window.innerHeight - box.top + 4}px` : "auto",
            });
        },

        move(step) {
            const last = this.visible.length - 1;
            let next = this.active + step;
            while (this.visible[next]?.disabled) next += step;
            if (next < 0 || next > last) return;
            this.active = next;
            this.$nextTick(() => this.reveal());
        },

        reveal() {
            this.$refs.list.querySelector("[data-active=true]")?.scrollIntoView({ block: "nearest" });
        },

        choose(option) {
            if (!option || option.disabled) return;
            const select = this.select();
            // The list may have been refreshed while open, so match by value as well
            const index = select.options[option.index]?.value === option.value
                ? option.index
                : [...select.options].findIndex((o) => o.value === option.value);
            const changed = index !== -1 && index !== select.selectedIndex;
            if (changed) select.selectedIndex = index;
            this.close(true);
            if (changed) {
                select.dispatchEvent(new Event("input", { bubbles: true }));
                select.dispatchEvent(new Event("change", { bubbles: true }));
            }
        },
    }));
});
