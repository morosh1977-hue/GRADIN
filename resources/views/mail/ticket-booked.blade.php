<x-mail::message>
# Votre billet est confirmé

Bonjour {{ $name }},

Votre place est gardée. Le PDF est joint à cet e-mail. Vous pouvez aussi le télécharger depuis Mes billets.

**{{ $match }}**
{{ $when }}
{{ $place }}

Tribune {{ $stand }} · Secteur {{ $sector }} · Siège {{ $seat }} · Rang {{ $row }}

Code : **{{ $code }}**

Présentez ce billet à la porte, 45 minutes avant le début.

GRADIN
</x-mail::message>
