<?php if (isset($component)) { $__componentOriginalaa758e6a82983efcbf593f765e026bd9 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalaa758e6a82983efcbf593f765e026bd9 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => $__env->getContainer()->make(Illuminate\View\Factory::class)->make('mail::message'),'data' => []] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('mail::message'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes([]); ?>
# Votre billet est confirmé

Bonjour <?php echo new \Illuminate\Support\EncodedHtmlString($name); ?>,

Votre place est gardée. Le PDF est joint à cet e-mail. Vous pouvez aussi le télécharger depuis Mes billets.

**<?php echo new \Illuminate\Support\EncodedHtmlString($match); ?>**
<?php echo new \Illuminate\Support\EncodedHtmlString($when); ?>

<?php echo new \Illuminate\Support\EncodedHtmlString($place); ?>


Tribune <?php echo new \Illuminate\Support\EncodedHtmlString($stand); ?> · Secteur <?php echo new \Illuminate\Support\EncodedHtmlString($sector); ?> · Siège <?php echo new \Illuminate\Support\EncodedHtmlString($seat); ?> · Rang <?php echo new \Illuminate\Support\EncodedHtmlString($row); ?>


Code : **<?php echo new \Illuminate\Support\EncodedHtmlString($code); ?>**

Présentez ce billet à la porte, 45 minutes avant le début.

GRADIN
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalaa758e6a82983efcbf593f765e026bd9)): ?>
<?php $attributes = $__attributesOriginalaa758e6a82983efcbf593f765e026bd9; ?>
<?php unset($__attributesOriginalaa758e6a82983efcbf593f765e026bd9); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalaa758e6a82983efcbf593f765e026bd9)): ?>
<?php $component = $__componentOriginalaa758e6a82983efcbf593f765e026bd9; ?>
<?php unset($__componentOriginalaa758e6a82983efcbf593f765e026bd9); ?>
<?php endif; ?>
<?php /**PATH /Users/mac/Documents/GRADIN/resources/views/mail/ticket-booked.blade.php ENDPATH**/ ?>