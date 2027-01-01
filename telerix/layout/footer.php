<?php require_once(__DIR__ . '/../lib/telerix.php') ?>
<footer class="tx-fuss">TELERIX <?= TELERIX_VERSION ?> · © 2020–<?= date('Y') ?></footer>
<script src="telerix.js?v=<?= filemtime(__DIR__ . '/../telerix.js') ?>"></script>
</body>
</html>
