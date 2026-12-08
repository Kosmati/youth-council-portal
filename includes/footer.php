<?php
/**
 * includes/footer.php
 * Shared page footer. Also hands the few strings that JavaScript needs to
 * app.js as JSON, so the client-side messages follow the interface language.
 *
 * @author Mateusz Kostrzeński
 */
$jsKeys = ['vote.support', 'vote.supported', 'vote.withdraw', 'voters.none', 'voters.loading',
           'js.network_error', 'js.vote_failed', 'results.showing',
           'val.required', 'val.min', 'val.max'];
$jsStrings = [];
foreach ($jsKeys as $k) {
    $jsStrings[$k] = tr($k);   // raw text; the {placeholders} are filled in by app.js
}
?>
</main>
<!-- Footer shown on every HTML page (all pages include this file). Credit text comes from the language files. -->
<footer class="site-footer">
    <div class="container">
        <p><?= t('footer.text') ?></p>
        <p class="credit"><?= t('footer.credit') ?></p>
    </div>
</footer>
<!-- HEX flags make the JSON safe to embed inside an HTML <script> block -->
<script type="application/json" id="i18n-data"><?= json_encode($jsStrings, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script src="js/app.js"></script>
</body>
</html>
