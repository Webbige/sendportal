@extends('sendportal::layouts.app')

@section('heading', __('Edit Workspace'))

@section('content')
    <div class="row">
        <div class="col-lg-8 offset-lg-2">

            <div class="card">
                <div class="card-header">
                    {{ __('Update Workspace Name') }}
                </div>

                <div class="card-body">
                    <form action="{{ route('workspaces.update', $workspace) }}" method="post">
                        @csrf
                        @method('PUT')
                        <div class="form-group row">
                            <label for="workspace_name"
                                   class="col-md-2 col-form-label">{{ __('Workspace Name') }}</label>

                            <div class="col-md-6">
                                <input type="text" id="edit-workspace-name" class="form-control" name="workspace_name"
                                       value="{{ $workspace->name }}">
                            </div>
                        </div>

                        <input type="submit" class="btn btn-sm btn-primary" value="{{ __('Save') }}">
                    </form>
                </div>
            </div>

            <div class="card mt-3">
                <div class="card-header">
                    {{ __('Aanmelden via de website') }}
                </div>
                <div class="card-body">
                    <p>{{ __('Plak dit formulier in de website van deze workspace (in WordPress: een Custom HTML-blok). Bezoekers blijven op die site. De CSS van de website bepaalt de vormgeving.') }}</p>
                    <p>{{ __('De eerste inschrijving maakt in deze workspace de lijst (tag) Websitebezoekers aan. Daarna komen nieuwe aanmeldingen in dezelfde lijst terecht.') }}</p>
                    <p>{{ __('Geef dit blok aan de webdesigner van de klant. Elk workspace heeft een eigen formulier; gebruik niet het formulier van een andere workspace.') }}</p>
                    @if ($hostedSignupUrl)
                        <p>
                            {{ __('Er is ook een SendPortal-pagina, alleen voor Doppia Vu:') }}
                            <a href="{{ $hostedSignupUrl }}">{{ $hostedSignupUrl }}</a>
                            {{ __('Die pagina heeft de SendPortal-huisstijl. Voor de eigen website gebruik je het formulier hieronder.') }}
                        </p>
                    @else
                        <p>{{ __('De pagina /subscribe op SendPortal is alleen voor Doppia Vu. Voor deze workspace bestaat geen eigen SendPortal-aanmeldpagina. Gebruik het formulier hieronder.') }}</p>
                    @endif
                    <textarea class="form-control" rows="18" readonly onclick="this.select()">{{ $signupSnippet }}</textarea>
                </div>
            </div>

        </div>
    </div>
@endsection
