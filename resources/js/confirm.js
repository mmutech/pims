/**
 * System-wide confirmation dialog.
 *
 * Replaces the browser's native `confirm()` prompts (and Livewire's
 * `wire:confirm`) with the in-app modal rendered by <x-confirm-dialog />.
 *
 * Usage: add `data-confirm="Message"` to any clickable element that also has
 * a `wire:click` handler. Optional attributes:
 *   data-confirm-heading="..."  override the dialog heading
 *   data-confirm-label="..."    override the accept button label
 *   data-confirm-tone="danger"  force the destructive (red) styling
 */

const DESTRUCTIVE = /\b(delete|remove|reject|revoke|deactivate|discard|withdraw)\b/i;

const ACTIONS = [
    [/delete/i, 'Delete'],
    [/remove/i, 'Remove'],
    [/reject/i, 'Reject'],
    [/revoke/i, 'Revoke'],
    [/deactivate/i, 'Deactivate'],
    [/discard/i, 'Discard'],
    [/withdraw/i, 'Withdraw'],
];

let pendingTrigger = null;

function currentDialog() {
    return document.getElementById('app-confirm-dialog');
}

function acceptLabelFor(message) {
    for (const [pattern, label] of ACTIONS) {
        if (pattern.test(message)) {
            return label;
        }
    }

    return 'Confirm';
}

function bindDialog(dialog) {
    if (dialog.dataset.bound === 'true') {
        return;
    }

    dialog.dataset.bound = 'true';

    dialog.addEventListener('close', () => {
        const trigger = pendingTrigger;
        pendingTrigger = null;

        if (dialog.returnValue !== 'confirm' || !trigger) {
            return;
        }

        // Let this click through the global capture handler and reach Livewire.
        trigger.dataset.confirmBypass = '1';
        trigger.click();

        if (trigger.dataset.confirmBypass) {
            delete trigger.dataset.confirmBypass;
        }
    });

    // Clicking the backdrop (the dialog element itself) cancels.
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            dialog.close('cancel');
        }
    });
}

function openDialog(trigger) {
    const dialog = currentDialog();

    if (!dialog || dialog.open) {
        return;
    }

    const message = trigger.getAttribute('data-confirm') || 'Are you sure you want to continue?';
    const destructive = trigger.getAttribute('data-confirm-tone') === 'danger' || DESTRUCTIVE.test(message);

    bindDialog(dialog);

    dialog.dataset.tone = destructive ? 'danger' : 'primary';
    dialog.querySelector('[data-confirm-heading]').textContent =
        trigger.getAttribute('data-confirm-heading') || 'Confirm action';
    dialog.querySelector('[data-confirm-message]').textContent = message;
    dialog.querySelector('[data-confirm-accept]').textContent =
        trigger.getAttribute('data-confirm-label') || (destructive ? acceptLabelFor(message) : 'Confirm');

    pendingTrigger = trigger;
    dialog.returnValue = '';
    dialog.showModal();
    dialog.querySelector('[data-confirm-cancel]').focus();
}

document.addEventListener(
    'click',
    (event) => {
        const accept = event.target.closest('[data-confirm-accept]');

        if (accept) {
            event.preventDefault();
            accept.closest('dialog')?.close('confirm');

            return;
        }

        const cancel = event.target.closest('[data-confirm-cancel]');

        if (cancel) {
            event.preventDefault();
            cancel.closest('dialog')?.close('cancel');

            return;
        }

        const trigger = event.target.closest('[data-confirm]');

        if (!trigger) {
            return;
        }

        // Second click dispatched after the user accepted the dialog.
        if (trigger.dataset.confirmBypass === '1') {
            delete trigger.dataset.confirmBypass;

            return;
        }

        event.preventDefault();
        event.stopPropagation();
        event.stopImmediatePropagation();
        openDialog(trigger);
    },
    true,
);
