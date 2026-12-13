<?php
/**
 * SmartFactory MES - Shared Application Footer
 */
?>
        </main>

        <footer class="app-footer">
            <span>&copy; <?= date('Y') ?> <?= e(APP_NAME) ?> &mdash; Manufacturing Execution System</span>
            <span>Plant Operations Console</span>
        </footer>
    </div>
</div>

<!-- Reusable Confirmation Modal -->
<div class="modal-backdrop" id="confirmModal" hidden>
    <div class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="confirmModalTitle">
        <div class="modal-header">
            <h3 id="confirmModalTitle">Confirm Action</h3>
            <button type="button" class="modal-close" id="confirmModalClose" aria-label="Close">&times;</button>
        </div>
        <div class="modal-body">
            <p id="confirmModalMessage">Are you sure you want to proceed?</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" id="confirmModalCancel">Cancel</button>
            <button type="button" class="btn btn-danger" id="confirmModalSubmit">Confirm</button>
        </div>
    </div>
</div>

<script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>
