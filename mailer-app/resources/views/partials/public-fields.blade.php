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
@endphp

@if($twoSteps)
    <div class="pub-steps" aria-hidden="true">
        <span class="pub-step-dot" data-dot="1"></span><span class="pub-step-line"></span><span class="pub-step-dot" data-dot="2"></span>
    </div>
    <div class="pub-step-label text-center small mb-3">Étape <span data-step-current>{{ $startStep }}</span> sur 2</div>
@endif

@foreach($byStep as $step => $fields)
    <div class="pub-step" data-step="{{ $step }}" @if($twoSteps && $step != $startStep) hidden @endif>
        @foreach($fields as $field)
            @include('partials.public-field', ['field' => $field, 'old' => $old])
        @endforeach

        @if($twoSteps && $step == 1)
            <button type="button" class="pub-submit" data-next>{{ $form['next_label'] ?? 'Continuer' }}</button>
        @else
            @if($withSubmit ?? true)
                <button type="submit" class="pub-submit">{{ $form['submit_label'] }}</button>
            @endif
            @if($twoSteps)
                <div class="text-center mt-3"><button type="button" class="btn btn-link btn-sm text-secondary text-decoration-none" data-prev><i class="bi bi-arrow-left"></i> Étape précédente</button></div>
            @endif
        @endif
    </div>
@endforeach

@if($twoSteps)
    <script>
    (() => {
        const form = document.currentScript.closest('form');
        const steps = form.querySelectorAll('.pub-step');
        const show = (n, scroll = true) => {
            steps.forEach(s => s.hidden = s.dataset.step !== String(n));
            form.querySelectorAll('[data-dot]').forEach(d => d.classList.toggle('on', Number(d.dataset.dot) <= n));
            form.querySelector('[data-step-current]').textContent = n;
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
        form.querySelector('[data-prev]')?.addEventListener('click', () => show(1));
        // Touche Entrée dans un champ de l'étape 1 : passer à l'étape 2 au lieu d'envoyer.
        form.addEventListener('keydown', e => {
            if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA' && !form.querySelector('.pub-step[data-step="1"]').hidden) {
                e.preventDefault();
                form.querySelector('[data-next]').click();
            }
        });
        show({{ $startStep }}, false);
    })();
    </script>
@endif
