{{-- Address fields of Admin > Email: type an address, press Enter, comma or space (or paste a list); each becomes a chip. --}}
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('emailChips', (initial = [], disabled = false) => ({
        list: Array.isArray(initial) ? [...initial] : [],
        draft: '',
        error: '',
        disabled,
        valid(address) {
            return /^[^\s@,;<>"]+@[^\s@,;<>"]+\.[^\s@,;<>"]{2,}$/.test(address);
        },
        add(raw = this.draft) {
            const bad = [];
            String(raw).split(/[\s,;]+/).map((a) => a.trim().toLowerCase()).filter(Boolean).forEach((address) => {
                if (!this.valid(address)) { bad.push(address); return; }
                if (!this.list.includes(address)) this.list.push(address);
            });
            this.draft = bad.join(' ');
            this.error = bad.length ? `"${bad[0]}" is not an email address.` : '';
            this.$dispatch('chips-changed');
        },
        remove(i) {
            this.list.splice(i, 1);
            this.$dispatch('chips-changed');
        },
        key(e) {
            if (['Enter', ',', ' ', ';', 'Tab'].includes(e.key) && this.draft.trim()) {
                if (e.key !== 'Tab') e.preventDefault();
                this.add();
            } else if (e.key === 'Backspace' && !this.draft && this.list.length) {
                this.remove(this.list.length - 1);
            }
        },
        paste(e) {
            const text = (e.clipboardData || window.clipboardData).getData('text');
            if (/[\s,;]/.test(text.trim())) { e.preventDefault(); this.add(this.draft + ' ' + text); }
        },
    }));
});
</script>
