// Long modals (x-ui.modal): the footer with the save button stays visible while the body
// scrolls, so a field with a validation error can be out of sight. After a save from a modal,
// bring the first invalid field into view and focus it.

let pending = null;

document.addEventListener(
    'submit',
    (event) => {
        pending = event.target.closest('[data-modal]');
    },
    true,
);
document.addEventListener(
    'click',
    (event) => {
        const button = event.target.closest('[data-modal] button');
        if (button && (button.type === 'submit' || button.hasAttribute('wire:click'))) {
            pending = button.closest('[data-modal]');
        }
    },
    true,
);

const boot = () => {
    window.Livewire.hook('commit', ({ succeed }) => {
        succeed(() => {
            const dialog = pending;
            pending = null;
            if (!dialog) return;
            requestAnimationFrame(() => {
                const field = dialog.querySelector('[data-modal-body] [aria-invalid="true"]');
                if (!field || field.offsetParent === null) return;
                field.scrollIntoView({ block: 'center', behavior: 'auto' });
                field.focus({ preventScroll: true });
            });
        });
    });
};
if (window.Livewire) boot();
else document.addEventListener('livewire:init', boot);
