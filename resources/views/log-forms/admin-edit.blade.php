<!doctype html>
<html lang="de">

@include('partials.head', ['title' => 'Eintrag bearbeiten', 'withBootstrapIcons' => true])

<body>
    @include('partials.admin_navbar', ['active' => 'workers'])

    <div class="container my-3">
        <h1 class="h2">{{ $worker->full_name }}</h1>
        <a href="{{ route('worker.show', ['worker_id' => $worker->id]) }}" class="btn btn-secondary mb-3">
            Zurück zu den Einträgen
        </a>

        <x-dynamic-component
            :component="$logType . '-form'"
            :projects="$projects"
            :prefill="$prefill"
            :worker_id="$worker->id"
            :editingLogId="$editingLogId"
            :adminEdit="true"
        />
    </div>
</body>

</html>
