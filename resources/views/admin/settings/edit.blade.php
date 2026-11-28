@extends('layouts.app')
@section('title', 'Paramètres')
@section('content')
<div class="pagehead"><div><h1>Paramètres</h1>
  <div class="sub">{{ $institution ? 'Réglages propres à '.$institution->nom : 'Réglages communs à toutes les juridictions' }}</div></div></div>
<form method="post" action="{{ route('admin.settings.update') }}" class="panel" style="max-width:640px">@csrf @method('put')
  <div class="field"><label>Nom de l'application (sigle){{ $institution ? '' : ' *' }}</label>
    <input name="sigle" maxlength="60" @required(! $institution) value="{{ old('sigle', $institution ? $values['sigle'] : config('sigaci.sigle')) }}" placeholder="{{ $national['sigle'] }}">
    <small>Affiché dans le menu, le titre des pages, la page de connexion, les documents et les courriels.
      @if ($institution) Laissez vide pour reprendre celui du niveau national : « {{ $national['sigle'] }} ». @endif</small></div>
  <div class="field"><label>Nom complet de l'application</label>
    <input name="nom" maxlength="190" value="{{ old('nom', $values['nom'] ?? '') }}" placeholder="{{ $national['nom'] }}">
    <small>Affiché sous le sigle. Laissez vide pour reprendre {{ $institution ? 'celui du niveau national' : 'celui par défaut' }}.</small></div>
  @if ($institution)
    <p class="sub">Message de bienvenue du bandeau : « Bienvenue au {{ $institution->nom }} ! » (nom de la juridiction, modifiable par l'administrateur national dans Institutions).</p>
  @endif
  <div class="actions"><button>Enregistrer</button></div>
</form>
@endsection
