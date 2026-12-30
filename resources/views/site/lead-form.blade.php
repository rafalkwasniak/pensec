{{-- Formularz wyceny. Obsługa: LeadController. --}}
@if (session('lead_status') === 'ok')
    <p class="notice" role="status" tabindex="-1" data-form-answer>Zapytanie zostało przyjęte. Odpowiedź zostanie wysłana na podany adres e-mail.</p>
    {{-- Read by the analytics loader in partials/cookie-consent, only after consent. --}}
    <script>window.pensecLeadSent = true;</script>
@elseif ($errors->any())
    <p class="notice" role="alert" tabindex="-1" data-form-answer>Formularz wymaga poprawy zaznaczonych pól.</p>
@endif

@php
    $invalid = fn (string $field): string => $errors->has($field) ? 'aria-invalid="true" aria-describedby="'.$field.'-error"' : '';
@endphp
<form class="form" method="POST" action="{{ route('contact.lead') }}">
    @csrf

    {{-- Honeypot: ukryte pole, którego człowiek nie wypełni. --}}
    <div class="trap" aria-hidden="true">
        <label>Zostaw to pole puste
            <input type="text" name="website" tabindex="-1" autocomplete="off">
        </label>
    </div>

    <div>
        <label for="name">Imię i nazwisko</label>
        <input class="field" id="name" name="name" value="{{ old('name') }}" maxlength="120" autocomplete="name" required {!! $invalid('name') !!}>
        @error('name') <p class="field-error" id="name-error">{{ $message }}</p> @enderror
    </div>
    <div>
        <label for="email">E-mail</label>
        <input class="field" id="email" name="email" type="email" value="{{ old('email') }}" maxlength="190" autocomplete="email" required {!! $invalid('email') !!}>
        @error('email') <p class="field-error" id="email-error">{{ $message }}</p> @enderror
    </div>
    <div class="full">
        <label for="company">Firma (opcjonalnie)</label>
        <input class="field" id="company" name="company" value="{{ old('company') }}" maxlength="160" autocomplete="organization" {!! $invalid('company') !!}>
        @error('company') <p class="field-error" id="company-error">{{ $message }}</p> @enderror
    </div>
    <div class="full">
        <label for="message">Krótki opis środowiska</label>
        <textarea class="field" id="message" name="message" rows="5" maxlength="4000" required placeholder="Przybliżona liczba urządzeń, liczba lokalizacji, automatyka przemysłowa" {!! $invalid('message') !!}>{{ old('message') }}</textarea>
        @error('message') <p class="field-error" id="message-error">{{ $message }}</p> @enderror
    </div>
    <p class="full note">
        Dane z formularza są przetwarzane wyłącznie w celu obsługi zapytania.
        Szczegóły zawiera <a href="/polityka-prywatnosci">polityka prywatności</a>.
    </p>
    <div class="full">
        <button class="button" type="submit">Wyślij zapytanie</button>
    </div>
</form>
