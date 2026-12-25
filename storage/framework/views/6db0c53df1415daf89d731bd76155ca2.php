<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8" />
  <title>GRADIN — <?php echo e($code); ?></title>
  <style>
    /* Page sombre : le billet dessiné occupe toute la feuille. */
    @page { margin: 0; }
    * { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; background: #12100e; }
    img { display: block; width: 100%; height: auto; }
  </style>
</head>
<body>
  <img src="<?php echo e($ticketImage); ?>" alt="Billet GRADIN <?php echo e($code); ?>" />
</body>
</html>
<?php /**PATH /Users/mac/Documents/GRADIN/resources/views/tickets/pdf.blade.php ENDPATH**/ ?>