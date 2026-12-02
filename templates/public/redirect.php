<div class="thanks" role="status">
    <div class="thanks-icon" aria-hidden="true">✓</div>
    <p>Gràcies! Hem rebut les teves dades.</p>
    <p><a class="submit" href="<?= e($form['redirect_url']) ?>" target="_top" id="continue">Continua</a></p>
</div>
<script>
(function () {
    var url = document.getElementById('continue').href;
    try { window.top.location.href = url; } catch (e) { window.location.href = url; }
})();
</script>
