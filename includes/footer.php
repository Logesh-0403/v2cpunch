<?php
/**
 * VibeTrack – Common Footer
 * file: includes/footer.php
 */
?>
  </main>
</div> <!-- /main-content -->
</div> <!-- /app-wrapper -->

<!-- Bootstrap 5 JS Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

<!-- Core App Scripts -->
<script src="<?= BASE_URL ?>/assets/js/app.js?v=<?= APP_VERSION ?>.<?= time() ?>"></script>

<script>
  // Refresh icons when dynamically loaded
  if (window.lucide) {
    lucide.createIcons();
  }
</script>
</body>
</html>

