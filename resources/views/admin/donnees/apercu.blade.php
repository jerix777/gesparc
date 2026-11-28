@extends('layouts.app')
@section('title', 'Import – '.$jeu::titre())
@section('content')
@php($t = $resultat['totaux'])
@php($couleur = ['créée' => 'green', 'mise à jour' => 'amber', 'inchangée' => '', 'refusée' => 'red'])
<div class="pagehead"><div><h1>{{ $jeton ? 'Aperçu de l\'import' : 'Import terminé' }} – {{ $jeu::titre() }}</h1>
  <div class="sub">{{ $nom }} · {{ $institution->nom }}</div></div></div>

@if ($jeton)
  <div class="alert">Aperçu : <b>rien n'a encore été enregistré</b>. Vérifiez les lignes ci-dessous, puis confirmez.</div>
@else
  <div class="alert ok">Import enregistré.</div>
@endif

<div class="cards">
  <div class="card"><span class="l">{{ $jeton ? 'À créer' : 'Créées' }}</span><span class="n">{{ $t['créée'] }}</span></div>
  <div class="card"><span class="l">{{ $jeton ? 'À mettre à jour' : 'Mises à jour' }}</span><span class="n">{{ $t['mise à jour'] }}</span></div>
  <div class="card"><span class="l">Inchangées</span><span class="n">{{ $t['inchangée'] }}</span></div>
  <div class="card"><span class="l">Refusées</span><span class="n">{{ $t['refusée'] }}</span></div>
</div>

<div class="panel">
  <p><b>Colonnes lues :</b> {{ implode(', ', $resultat['colonnes']) }}.
  @if ($resultat['ignorees'])<br><b>Colonnes ignorées :</b> {{ implode(', ', $resultat['ignorees']) }} (informatives ou inconnues).@endif</p>
  @if ($jeton)
  <div class="actions">
    <form method="post" action="{{ route('admin.donnees.confirm', $type) }}">@csrf
      <input type="hidden" name="jeton" value="{{ $jeton }}">
      <button @disabled($t['créée'] + $t['mise à jour'] === 0)>Confirmer l'import{{ $t['refusée'] ? ' (les lignes refusées seront ignorées)' : '' }}</button>
    </form>
    <a class="btn secondary" href="{{ route('admin.donnees.index', ['institution' => $institution->id]) }}">Annuler</a>
  </div>
  @else
  <div class="actions"><a class="btn" href="{{ route('admin.donnees.index', ['institution' => $institution->id]) }}">Retour à Import / Export</a></div>
  @endif
</div>

<div class="panel tablewrap"><table><thead><tr><th>Ligne</th><th>Enregistrement</th><th>Action</th><th>Remarque</th></tr></thead><tbody>
@forelse ($resultat['lignes'] as $l)
  <tr><td>{{ $l['numero'] }}</td><td>{{ $l['libelle'] }}</td><td><span class="pill {{ $couleur[$l['action']] }}">{{ ucfirst($l['action']) }}</span></td><td>{{ $l['remarque'] }}</td></tr>
@empty
  <tr><td colspan="4" class="empty">Aucune ligne de données dans le fichier.</td></tr>
@endforelse
</tbody></table></div>
@endsection
