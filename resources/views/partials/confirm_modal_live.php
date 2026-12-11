<?php
/**
 * The confirmation dialog of layout.php (window.confirmModal()) for the
 * standalone live views (FOH run sheet, display client), which load neither
 * layout.php nor app.css: same structure, texts and behaviour, styled here
 * with the page's colour variables (--panel, --line, --text, --muted).
 * window.confirmModal(message, style, options) returns a Promise<boolean>;
 * style 'danger' shows the warning icon and a red button and focuses
 * "Abbrechen"; options.okLabel names the button after the action.
 */

use function App\Infrastructure\Http\e;
use function App\Infrastructure\Http\t;

?>
<style>
    #live-confirm-dialog { width: min(26rem, calc(100vw - 2rem)); padding: 0; border: 1px solid var(--line, #d9deea); border-radius: .75rem;
        background: var(--panel, #fff); color: var(--text, #0d1324); box-shadow: 0 20px 50px rgba(0,0,0,.45); }
    #live-confirm-dialog::backdrop { background: rgba(2,6,23,.6); }
    #live-confirm-dialog .lc-body { display: flex; gap: 1rem; padding: 1.5rem 1.5rem 1.25rem; }
    #live-confirm-dialog .lc-icon { flex: none; display: flex; align-items: center; justify-content: center; width: 2.5rem; height: 2.5rem; border-radius: 999px;
        background: rgba(96,165,250,.15); color: #3b82f6; }
    #live-confirm-dialog .lc-icon.danger { background: rgba(239,68,68,.15); color: #ef4444; }
    #live-confirm-dialog .lc-icon svg { width: 1.25rem; height: 1.25rem; }
    #live-confirm-dialog .lc-icon svg[hidden] { display: none; } /* "hidden" alone does not hide SVG elements */
    #live-confirm-dialog h2 { margin: .35rem 0 0; font-size: 1rem; font-weight: 600; }
    #live-confirm-dialog p { margin: .4rem 0 0; font-size: .875rem; line-height: 1.5; color: var(--muted, #5a6683); }
    #live-confirm-dialog .lc-actions { display: flex; justify-content: flex-end; gap: .5rem; padding: 1rem 1.5rem; border-top: 1px solid var(--line, #d9deea); }
    #live-confirm-dialog button { padding: .5rem 1rem; border-radius: .375rem; font-family: inherit; font-size: .875rem; font-weight: 500; cursor: pointer; }
    #live-confirm-dialog .lc-cancel { border: 1px solid var(--line, #d9deea); background: transparent; color: inherit; }
    #live-confirm-dialog .lc-ok { border: 1px solid transparent; background: #2563eb; color: #fff; }
    #live-confirm-dialog .lc-ok.danger { background: #dc2626; }
</style>
<dialog id="live-confirm-dialog" aria-labelledby="live-confirm-title" aria-describedby="live-confirm-message">
    <div class="lc-body">
        <span class="lc-icon" aria-hidden="true">
            <svg data-icon="default" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zM8.94 6.94a.75.75 0 11-1.061-1.061 3 3 0 112.871 5.026v.345a.75.75 0 01-1.5 0v-.5c0-.72.57-1.172 1.081-1.287A1.5 1.5 0 108.94 6.94zM10 15a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd"/></svg>
            <svg data-icon="danger" hidden viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 5zm0 9a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd"/></svg>
        </span>
        <div>
            <h2 id="live-confirm-title"><?= e(t('confirm.title')) ?></h2>
            <p id="live-confirm-message"></p>
        </div>
    </div>
    <div class="lc-actions">
        <button type="button" class="lc-cancel"><?= e(t('common.cancel')) ?></button>
        <button type="button" class="lc-ok"><?= e(t('confirm.ok')) ?></button>
    </div>
</dialog>
<script>
(function () {
    var dialog = document.getElementById('live-confirm-dialog');
    var title = document.getElementById('live-confirm-title');
    var message = document.getElementById('live-confirm-message');
    var icon = dialog.querySelector('.lc-icon');
    var ok = dialog.querySelector('.lc-ok');
    var cancel = dialog.querySelector('.lc-cancel');
    var DEFAULT_TITLE = title.textContent;
    var DEFAULT_OK = ok.textContent;
    var resolveCurrent = null;

    function settle(result) {
        var resolve = resolveCurrent;
        resolveCurrent = null;
        if (dialog.open) {
            dialog.close();
        }
        if (resolve) {
            resolve(result);
        }
    }

    ok.addEventListener('click', function () { settle(true); });
    cancel.addEventListener('click', function () { settle(false); });
    // Escape or a click on the backdrop: like "Abbrechen".
    // The close event arrives later; ignore it once the next question is already open.
    dialog.addEventListener('close', function () { if (!dialog.open) { settle(false); } });
    dialog.addEventListener('click', function (e) { if (e.target === dialog) { settle(false); } });

    window.confirmModal = function (text, style, options) {
        settle(false); // a question still open counts as cancelled
        var danger = style === 'danger';
        var okLabel = options && options.okLabel ? String(options.okLabel) : '';
        title.textContent = okLabel !== '' ? okLabel + '?' : DEFAULT_TITLE;
        ok.textContent = okLabel !== '' ? okLabel : DEFAULT_OK;
        message.textContent = text;
        icon.classList.toggle('danger', danger);
        ok.classList.toggle('danger', danger);
        // SVG elements have no .hidden property: set the attribute itself.
        icon.querySelector('[data-icon="default"]').toggleAttribute('hidden', danger);
        icon.querySelector('[data-icon="danger"]').toggleAttribute('hidden', !danger);

        return new Promise(function (resolve) {
            resolveCurrent = resolve;
            dialog.showModal();
            (danger ? cancel : ok).focus();
        });
    };
})();
</script>
