@extends('sendportal::layouts.base')

@section('title', __('Nieuwsbrief'))

@section('htmlBody')
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-8">

            @include('auth.partials.logo')

            <div class="card">
                <div class="card-header">
                    <div class="card-header-inner">
                        {{ __('Nieuwsbrief') }}
                    </div>
                </div>

                <div class="card-body">
                    @if(session()->has('success'))
                        <div class="alert alert-success" role="status">
                            {{ session('success') }}
                        </div>
                    @endif

                    <p>{{ __('Laat je e-mailadres achter om onze nieuwsbrief te ontvangen.') }}</p>

                    <form method="POST" action="{{ route('public.subscribe.store') }}">
                        @csrf

                        <div class="d-none" aria-hidden="true">
                            <label for="company">{{ __('Company') }}</label>
                            <input id="company" type="text" name="company" value="{{ old('company') }}" tabindex="-1" autocomplete="off">
                        </div>

                        <div class="form-group">
                            <label for="email">{{ __('E-mailadres') }}</label>
                            <input id="email" type="email" class="form-control{{ $errors->has('email') ? ' is-invalid' : '' }}" name="email" value="{{ old('email') }}" required autofocus>
                            @if ($errors->has('email'))
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $errors->first('email') }}</strong>
                                </span>
                            @endif
                        </div>

                        <div class="form-group">
                            <label for="first_name">{{ __('Voornaam') }} <span class="text-muted">({{ __('optioneel') }})</span></label>
                            <input id="first_name" type="text" class="form-control{{ $errors->has('first_name') ? ' is-invalid' : '' }}" name="first_name" value="{{ old('first_name') }}">
                        </div>

                        <div class="form-group">
                            <label for="last_name">{{ __('Achternaam') }} <span class="text-muted">({{ __('optioneel') }})</span></label>
                            <input id="last_name" type="text" class="form-control{{ $errors->has('last_name') ? ' is-invalid' : '' }}" name="last_name" value="{{ old('last_name') }}">
                        </div>

                        <button type="submit" class="btn btn-primary">{{ __('Inschrijven') }}</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
