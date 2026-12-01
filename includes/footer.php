    </main>
<?php
$u = current_user();
$bare = $bare ?? false;
if ($u && !$bare): ?>
  </div><!-- /.main -->
  <nav class="navbar" aria-label="主選單"><?php nav_items($nav, $active, $badge, 'bar-ind'); ?></nav>
  <?php if (!empty($fab) && $active !== 'new'): ?>
    <a class="fab-mobile" href="<?= url($fab[0]) ?>"><md-ripple></md-ripple><md-icon><?= $fab[2] ?></md-icon><?= e($fab[1]) ?></a>
  <?php endif ?>
<?php endif ?>
</div><!-- /.app -->

<div class="snackbar" id="snackbar" role="status" aria-live="polite">
  <md-icon id="snackbar-icon">check_circle</md-icon>
  <span class="msg" id="snackbar-msg"></span>
  <md-icon-button id="snackbar-close" aria-label="關閉"><md-icon>close</md-icon></md-icon-button>
</div>

<md-dialog id="confirm-dlg">
  <md-icon slot="icon" id="confirm-icon">help</md-icon>
  <div slot="headline" id="confirm-title">確定嗎？</div>
  <div slot="content" id="confirm-text"></div>
  <div slot="actions">
    <md-text-button value="cancel" id="confirm-cancel">取消</md-text-button>
    <md-filled-tonal-button value="ok" id="confirm-ok">確定</md-filled-tonal-button>
  </div>
</md-dialog>
</body>
</html>
