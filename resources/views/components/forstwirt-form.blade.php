{{-- resources/views/log-forms/forstwirt-form.blade.php --}}
@props(['projects', 'prefill' => [], 'worker_id', 'editingLogId' => null, 'adminEdit' => false])

@php
    $workTypes = [
        'motorsage' => __('form.motorsage'),
        'freischneider' => __('form.freischneider'),
        'seilmaschine' => __('form.seilmaschine'),
        'messkluppe' => __('form.messkluppe'),
        'reparatur' => __('form.reparatur'),
        'other' => __('form.other'),
    ];
    $workTypeCount = count($workTypes);

@endphp

<form id="forstwirt-log-form" class="container border rounded-2 position-relative mt-3" method="POST"
    action="{{ $editingLogId
        ? route($adminEdit ? 'log.forstwirt.update.admin' : 'log.forstwirt.update', ['worker_id' => $worker_id, 'log_id' => $editingLogId])
        : route('log.forstwirt.store') }}"
    data-log-type="forstwirt" data-method="{{ $editingLogId ? 'PUT' : 'POST' }}">
    @csrf
    @if ($adminEdit && $editingLogId)
        @method('PUT')
    @endif
    @if ($editingLogId)
        <input type="hidden" name="id" value="{{ $editingLogId }}">
    @endif
    <input type="hidden" name="worker_id" value="{{ $worker_id }}">
    @if ($adminEdit)
        <input type="hidden" name="date" value="{{ data_get($prefill, 'date') }}">
    @endif

    <div class="d-flex flex-row justify-content-between mb-1 mt-2">
        <label for="project_id" class="h3 form-label">{{ __('form.project') }}</label>
        @if (!$adminEdit)
            <span class="text-muted">{{ __('form.date') }}: {{ data_get($prefill, 'date') }}</span>
        <button type="button" class="btn-close" aria-label="{{ __('form.cancel') }}"
            onclick="cancelLogForm(this)"></button>
        @endif
    </div>

    @include('log-forms.partials.project-dropdown', [
        'projects' => $projects,
        'prefill' => $prefill,
    ])

    <!-- Work type -->

    <label for="work_type" class="form-label mb-3 h3">{{ __('form.working_type') }}</label>
    <div class="row">
        <div class="col-10 col-md-5 mb-3">
            @php($selectedWorkingType = old('work_type', data_get($prefill, 'working_type')))
            <select id="work_type" name="work_type" class="form-select" required>
                <option value="" {{ $selectedWorkingType ? '' : 'selected' }} disabled>
                    {{ __('form.select_work_type') }}</option>
                @foreach ($workTypes as $slug => $label)
                    <option value="{{ $slug }}" {{ old('work_type') === $slug ? 'selected' : '' }}>
                        {{ $label }}
                    </option>
                @endforeach
            </select>
        </div>
    </div>


    <!-- Time / duration -->
    <div class="row mb-2">
        <div class="col-6 col-md-3 mb-2">
            <label for="start" class="form-label">{{ __('form.from') }}</label>
            <input type="time" id="start" class="form-control" name="start" lang="de-DE" step="900"
                value="{{ old('start', data_get($prefill, 'start')) }}">
        </div>

        <div class="col-6 col-md-3 mb-2">
            <label for="end" class="form-label">{{ __('form.to') }}</label>
            <input type="time" id="end" class="form-control" name="end" lang="de-DE" step="900"
                value="{{ old('end', data_get($prefill, 'end')) }}">
        </div>

        <div class="col-6 col-md-3 mb-2">
            <label for="pause" class="form-label">{{ __('form.pause') }}</label>
            <input type="number" id="pause" class="form-control" name="pause" min="0" step="15"
                value="{{ old('pause', data_get($prefill, 'pause')) }}">
        </div>

        <div class="col-6 col-md-3 mb-2">
            <label for="sum" class="form-label">{{ __('form.working_time') }}</label>
            <input type="text" id="sum" class="form-control" name="sum" readonly
                value="{{ old('sum', data_get($prefill, 'sum')) }}">
        </div>
    </div>

    <!-- Comment -->
    <div class="mb-3">
        <label for="comment" class="form-label">{{ __('form.comment') }}</label>
        <textarea class="form-control" id="comment" name="comment" rows="3">{{ old('comment', data_get($prefill, 'comment')) }}</textarea>
    </div>

    <div class="container d-flex justify-content-center">
        <button class="btn btn-success my-3 me-3" type="submit">{{ __('form.submit') }}</button>
    </div>
</form>

<script>
    // Konvertiert eine Anzahl Minuten in einen HH:MM-String (z.B. 90 -> "01:30").
    function formatMinutesToHHMM(minutes) {
        const safeMinutes = Math.max(0, Math.round(minutes));
        const hours = Math.floor(safeMinutes / 60);
        const remainingMinutes = safeMinutes % 60;
        return `${String(hours).padStart(2, "0")}:${String(remainingMinutes).padStart(2, "0")}`;
    }

    function calculateForstwirtSum(form) {
        const startInput = form.querySelector('#start');
        const endInput = form.querySelector('#end');
        const pauseInput = form.querySelector('#pause');
        const sumInput = form.querySelector('#sum');

        if (!startInput || !endInput || !pauseInput || !sumInput) {
            return;
        }

        const start = startInput.value;
        const end = endInput.value;
        const pause = parseInt(pauseInput.value || 0, 10);

        if (!start || !end) {
            sumInput.value = "";
            return;
        }

        const startDate = new Date(`1970-01-01T${start}:00`);
        const endDate = new Date(`1970-01-01T${end}:00`);
        let diff = (endDate - startDate) / 60000;

        if (diff < 0) {
            diff += 24 * 60; // over midnight
        }

        diff -= pause;
        if (diff < 0) {
            diff = 0;
        }

        sumInput.value = formatMinutesToHHMM(diff);
    }

    function initForstwirtForm(form) {
        ["start", "end", "pause"].forEach(field => {
            const input = form.querySelector(`#${field}`);
            if (input) {
                input.addEventListener("input", () => calculateForstwirtSum(form));
            }
        });
    }

    function clearFormErrors(form) {
        const existing = form.querySelector('.form-errors-alert');
        if (existing) {
            existing.remove();
        }
    }

    function showFormErrors(form, errors) {
        clearFormErrors(form);

        const messages = Object.values(errors || {}).flat();
        if (!messages.length) {
            return;
        }

        const alert = document.createElement('div');
        alert.className = 'alert alert-danger form-errors-alert mt-2';
        alert.setAttribute('role', 'alert');

        const list = document.createElement('ul');
        list.className = 'mb-0 ps-3';
        messages.forEach(message => {
            const item = document.createElement('li');
            item.textContent = message;
            list.appendChild(item);
        });
        alert.appendChild(list);

        form.prepend(alert);
    }

    function initLogFormSubmit(form) {
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            clearFormErrors(form);

            const submitButton = form.querySelector('button[type="submit"]');
            submitButton.disabled = true;

            const formData = new FormData(form);
            const dateInput = document.getElementById('date');
            const workerInput = form.querySelector('[name="worker_id"]');
            const projectInput = form.querySelector('[name="project_id"]');
            formData.set('worker_id', workerInput.value);
            formData.set('project_id', projectInput.value);
            formData.set('date', dateInput.value);

            const method = form.dataset.method || 'POST';

            if (method !== 'POST') {
                formData.set('_method', method);
            }

            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: formData,
                });

                if (response.status === 422) {
                    const data = await response.json();
                    showFormErrors(form, data.errors);
                    submitButton.disabled = false;
                    return;
                }

                if (!response.ok) {
                    throw new Error(`Unexpected response: ${response.status}`);
                }

                const data = await response.json();
                const type = form.dataset.logType;

                form.outerHTML = data.html;
                document.getElementById(`btn-add-${type}`).disabled = false;
            } catch (err) {
                submitButton.disabled = false;
                showFormErrors(form, {
                    general: ['{{ __('form.save_error') }}']
                });
                console.error(err);
            }
        });

    }

    window.initLogFormSubmit = initLogFormSubmit;
    window.initForstwirtForm = initForstwirtForm;
</script>
