{{-- Champs + boutons d'un formulaire public, partagés entre le formulaire d'email et les vues.
     Formulaire en deux étapes : les champs de l'étape 1, un bouton (texte choisi) pour passer à l'étape 2, puis l'envoi.
     Variables : $form (config normalisée), $old (closure : clé -> ancienne valeur),
                 $withSubmit (facultatif, true par défaut : false = pas de bouton d'envoi, comme le formulaire de l'email) --}}
@php
    $twoSteps = ! empty($form['two_steps']);
    $byStep = collect($form['fields'])->groupBy(fn ($f) => $twoSteps ? ($f['step'] ?? 1) : 1);
    // Après une erreur de validation, on rouvre l'étape qui contient la première erreur.
    $errorKeys = collect($errors->keys())->map(fn ($k) => \Illuminate\Support\Str::after($k, 'answers.'))->map(fn ($k) => \Illuminate\Support\Str::before($k, '.'));
    $step1Keys = collect($byStep->get(1, []))->pluck('key');
    $startStep = $twoSteps && $errorKeys->isNotEmpty() && $errorKeys->intersect($step1Keys)->isEmpty() ? 2 : 1;
    // Première question de l'étape 1 : sa réponse est rappelée en haut de l'étape 2.
    $firstKey = $step1Keys->first();
    $firstVal = $firstKey ? $old($firstKey) : null;
@endphp

<div class="pub-form @if($twoSteps) pub-2step @endif">
@foreach($byStep as $step => $fields)
    <div class="pub-step" data-step="{{ $step }}" @if($twoSteps && $step != $startStep) hidden @endif>
        @if($twoSteps && $step == 2)
            {{-- Rappel de la réponse à la première question, avec retour à l'étape 1 --}}
            <button type="button" class="pub-recall" data-prev>
                <span class="pub-recall-back" aria-hidden="true"><i class="bi bi-chevron-left"></i></span>
                <span class="pub-recall-ic" aria-hidden="true"><i class="bi bi-person"></i></span>
                <span class="pub-recall-val" data-recall>{{ is_array($firstVal) ? implode(', ', $firstVal) : $firstVal }}</span>
            </button>
        @endif

        @foreach($fields as $field)
            @include('partials.public-field', ['field' => $field, 'old' => $old])
        @endforeach

        @if($twoSteps && $step == 1)
            <button type="button" class="pub-submit" data-next>{{ $form['next_label'] ?? 'Continuer' }}</button>
        @else
            @if($withSubmit ?? true)
                <button type="submit" class="pub-submit">{{ $form['submit_label'] }}</button>
            @endif
        @endif
    </div>
@endforeach
</div>

@if($twoSteps)
    <script>
    (() => {
        const form = document.currentScript.closest('form');
        const steps = form.querySelectorAll('.pub-step');
        const first = form.querySelector('[data-step="1"] input, [data-step="1"] textarea, [data-step="1"] select');
        const recall = form.querySelector('[data-recall]');
        const syncRecall = () => { if (recall && first && !recall.textContent.trim()) recall.textContent = (first.value || '').trim(); };
        const show = (n, scroll = true) => {
            steps.forEach(s => s.hidden = s.dataset.step !== String(n));
            if (n === 2) { recall.textContent = (first?.value || '').trim(); }
            if (scroll) form.scrollIntoView({ behavior: 'smooth', block: 'start' });
        };
        // Avant de passer à l'étape 2 : les champs obligatoires de l'étape 1 doivent être remplis.
        form.querySelector('[data-next]').addEventListener('click', () => {
            const step1 = form.querySelector('.pub-step[data-step="1"]');
            for (const el of step1.querySelectorAll('input, textarea, select')) {
                if (!el.checkValidity()) { el.reportValidity(); return; }
            }
            show(2);
        });
        form.querySelectorAll('[data-prev]').forEach(b => b.addEventListener('click', () => show(1)));
        // Touche Entrée dans un champ de l'étape 1 : passer à l'étape 2 au lieu d'envoyer.
        form.addEventListener('keydown', e => {
            if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA' && !form.querySelector('.pub-step[data-step="1"]').hidden) {
                e.preventDefault();
                form.querySelector('[data-next]').click();
            }
        });
        syncRecall();
        show({{ $startStep }}, false);
    })();
    </script>
@endif
