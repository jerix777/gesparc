@extends('layouts.app')
@section('title', 'Import / Export')
@section('content')
<div class="pagehead"><div><h1>Import / Export</h1>
  <div class="sub">Fichiers Excel (CSV) des données {{ $institution ? 'de '.$institution->nom : 'd\'une juridiction' }}</div></div></div>

@if ($institutions->isNotEmpty())
<form method="get" class="panel filters">
  <div><label>Juridiction</label><select name="institution" onchange="this.form.submit()">
    <option value="">Choisissez une juridiction…</option>
    @foreach ($institutions as $i)<option value="{{ $i->id }}" @selected($institution?->id === $i->id)>{{ $i->code }} – {{ $i->nom }}</option>@endforeach
  </select></div>
</form>
@endif

@if ($institution)
<div class="grid cols-2">
  @foreach ($jeux as $type => $titre)
  <div class="panel">
    <h2>{{ $titre }}</h2>
    <p><a class="btn secondary" href="{{ route('admin.donnees.export', ['type' => $type, 'institution' => $institution->id]) }}">⬇ Exporter (Excel)</a></p>
    <form method="post" action="{{ route('admin.donnees.preview', $type) }}" enctype="multipart/form-data">@csrf
      <input type="hidden" name="institution" value="{{ $institution->id }}">
      <div class="field"><label>Importer un fichier</label><input type="file" name="fichier" accept=".csv,text/csv" required></div>
      <div class="actions"><button>Voir l'aperçu</button></div>
    </form>
  </div>
  @endforeach
</div>

<div class="panel">
  <h2>Mode d'emploi</h2>
  <ol>
    <li><b>Exportez</b> le fichier : il sert de modèle, avec les données actuelles.</li>
    <li>Ouvrez-le dans Excel, <b>complétez ou corrigez</b> les lignes, ajoutez-en de nouvelles en bas.</li>
    <li>Enregistrez au format <b>CSV UTF-8 (délimité par des points-virgules)</b> (« CSV (séparateur : point-virgule) » convient aussi).</li>
    <li><b>Importez</b> le fichier : l'aperçu montre, ligne par ligne, ce qui sera créé, mis à jour ou refusé. Rien n'est enregistré avant votre confirmation.</li>
  </ol>
  <ul>
    <li>Les lignes sont reconnues par leur <b>N°</b> (personnel), sinon le <b>matricule</b> ; le <b>n° d'inventaire</b> (équipements) ; la <b>référence</b> (consommables) ; le <b>nom</b> (services). Réimporter le même fichier ne crée pas de doublon.</li>
    <li>Une colonne retirée du fichier n'est pas modifiée ; une cellule vidée efface la valeur (sauf les champs obligatoires).</li>
    <li>Rien n'est supprimé par un import. Le statut et l'affectation d'un équipement, le stock d'un consommable, la sortie d'un agent et les comptes se gèrent depuis leurs pages.</li>
    <li>Les espaces des matricules et des téléphones sont retirés automatiquement.</li>
  </ul>
</div>
@endif
@endsection
