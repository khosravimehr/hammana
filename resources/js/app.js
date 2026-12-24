import './session.js';
import './modal.js';

// Livewire 3 ships Alpine.js; page scripts register Alpine helpers here.
document.addEventListener('alpine:init', () => {
    // Countdown used by "resend code" buttons: x-data="countdown(90)".
    window.Alpine.data('countdown', (seconds) => ({
        left: seconds,
        timer: null,
        init() {
            this.start(seconds);
        },
        start(value) {
            clearInterval(this.timer);
            this.left = value;
            if (this.left > 0) {
                this.timer = setInterval(() => {
                    this.left = Math.max(0, this.left - 1);
                    if (this.left === 0) clearInterval(this.timer);
                }, 1000);
            }
        },
        get label() {
            const m = Math.floor(this.left / 60);
            const s = String(this.left % 60).padStart(2, '0');
            return `${m}:${s}`.replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d]);
        },
        destroy() {
            clearInterval(this.timer);
        },
    }));
});
