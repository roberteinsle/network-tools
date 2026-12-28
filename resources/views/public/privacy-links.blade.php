@php($settings = \App\Models\AppSetting::current())
@if ($settings->privacyConfigured())
    <nav aria-label="Rechtliches" style="padding: 1rem; text-align: center; font-size: 0.8rem">
        <a href="{{ route('privacy') }}" style="text-decoration: underline">Datenschutz</a>@if ($settings->imprint_url)
            · <a href="{{ $settings->imprint_url }}" rel="noopener noreferrer" style="text-decoration: underline">Impressum</a>
        @endif
    </nav>
@endif
