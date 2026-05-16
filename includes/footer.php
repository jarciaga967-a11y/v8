<?php $publicPage = $publicPage ?? false; ?>
<?php if ($publicPage): ?>
  <footer class="mt-16 border-t border-slate-200 bg-white">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 text-sm text-slate-600 flex flex-col md:flex-row justify-between items-center gap-4">
      <div>&copy; <?= date('Y') ?> <?= e(APP_NAME) ?>. All rights reserved.</div>
      <div>Built for Barangay Panipuan — modern, secure, and community-first.</div>
    </div>
  </footer>
<?php else: ?>
    </div>
  </main>
  <script src="<?= asset('js/app.js') ?>"></script>
<?php endif; ?>
</body>
</html>
