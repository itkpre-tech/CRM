(() => {
    document.addEventListener('click', event => {
        const button = event.target.closest('button[commandfor]');
        const dialog = button && document.getElementById(button.getAttribute('commandfor'));
        if (!dialog?.matches('dialog.leave-approval-dialog')) return;

        event.preventDefault();
        if (button.getAttribute('command') === 'show-modal') {
            if (!dialog.open) dialog.showModal();
        } else if (dialog.open) {
            dialog.close();
        }
    });

    document.querySelector('dialog[data-open-leave-review]')?.showModal();
})();
