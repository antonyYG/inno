
<x-admin-layout>

    <div class="space-y-6">

        {{-- ENCABEZADO --}}
        <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight text-slate-900">
                    Dashboard
                </h1>

                <p class="mt-1 text-sm text-slate-500">
                    Resumen general del control de asistencia y seguimiento de prácticas.
                </p>
            </div>

            <div class="inline-flex items-center gap-2 self-start rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-600 shadow-sm sm:self-auto">
                <i class="fa-solid fa-calendar-day text-slate-400"></i>

                <span class="font-medium">
                    {{ ucfirst(now()->locale('es')->translatedFormat('l, j \d\e F \d\e Y')) }}
                </span>
            </div>
        </header>


        {{-- INDICADORES DEL DÍA --}}
        <section aria-label="Indicadores del día"
            class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">

            {{-- Practicantes activos --}}
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-slate-500">
                            Practicantes activos
                        </p>

                        <p class="mt-2 text-3xl font-semibold tracking-tight text-slate-900">
                            {{ $dataDahboard['pracActivos'] }}
                        </p>

                        <p class="mt-1 text-xs text-slate-500">
                            Registrados actualmente
                        </p>
                    </div>

                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-blue-600 ring-1 ring-inset ring-blue-100">
                        <i class="fa-solid fa-users"></i>
                    </div>
                </div>
            </div>

            {{-- Asistencias --}}
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-slate-500">
                            Asistencias de hoy
                        </p>

                        <p class="mt-2 text-3xl font-semibold tracking-tight text-slate-900">
                            {{ $dataDahboard['attendaceToday'] }}
                        </p>

                        <p class="mt-1 text-xs text-slate-500">
                            Practicantes que asistieron
                        </p>
                    </div>

                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-green-50 text-green-600 ring-1 ring-inset ring-green-100">
                        <i class="fa-solid fa-calendar-check"></i>
                    </div>
                </div>
            </div>

            {{-- Tardanzas --}}
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-slate-500">
                            Tardanzas de hoy
                        </p>

                        <p class="mt-2 text-3xl font-semibold tracking-tight text-slate-900">
                            {{ $dataDahboard['tarToday'] }}
                        </p>

                        <p class="mt-1 text-xs text-slate-500">
                            Ingresos fuera del horario
                        </p>
                    </div>

                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-amber-50 text-amber-600 ring-1 ring-inset ring-amber-100">
                        <i class="fa-solid fa-clock"></i>
                    </div>
                </div>
            </div>

            {{-- Faltas --}}
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-slate-500">
                            Faltas de hoy
                        </p>

                        <p class="mt-2 text-3xl font-semibold tracking-tight text-slate-900">
                            {{ $dataDahboard['falToday'] }}
                        </p>

                        <p class="mt-1 text-xs text-slate-500">
                            Inasistencias registradas
                        </p>
                    </div>

                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-red-50 text-red-600 ring-1 ring-inset ring-red-100">
                        <i class="fa-solid fa-calendar-xmark"></i>
                    </div>
                </div>
            </div>

        </section>


        {{-- GRÁFICOS --}}
        <section aria-label="Gráficos de asistencia"
            class="grid grid-cols-1 gap-4 xl:grid-cols-5">

            <x-weekly-attendance
                :attendance-week="$dataDahboard['attendanceWeek']"
                class="xl:col-span-3"
            />

            <x-area-doughnut
                :areas="$dataDahboard['areas']"
                class="xl:col-span-2"
            />

        </section>


        {{-- SEGUIMIENTO DE PRÁCTICAS --}}
        <section aria-label="Seguimiento de prácticas"
            class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">

            {{-- Cabecera --}}
            <div class="flex flex-col gap-3 border-b border-slate-200 p-5 sm:flex-row sm:items-center sm:justify-between">

                <div>
                    <h2 class="text-base font-semibold text-slate-900">
                        Seguimiento de prácticas
                    </h2>

                    <p class="mt-1 text-sm text-slate-500">
                        Control de horas acumuladas y cumplimiento de los practicantes.
                    </p>
                </div>

                <div class="inline-flex w-fit items-center gap-2 rounded-lg bg-blue-50 px-3 py-2 text-xs font-medium text-blue-700">
                    <i class="fa-solid fa-chart-line"></i>
                    Progreso de prácticas
                </div>

            </div>


            {{-- Lista de practicantes --}}
            @if ($dataDahboard['seguimientoPracticantes']->isNotEmpty())

                <div class="divide-y divide-slate-100">

                    @foreach ($dataDahboard['seguimientoPracticantes'] as $practicante)

                        <article class="p-5 transition hover:bg-slate-50/70">

                            <div class="flex flex-col gap-5">

                                {{-- Información personal --}}
                                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">

                                    <div class="flex min-w-0 items-center gap-3">

                                        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-sm font-semibold uppercase text-slate-600">
                                            {{ substr($practicante['nombre'], 0, 1) }}{{ substr($practicante['apellidos'], 0, 1) }}
                                        </div>

                                        <div class="min-w-0">
                                            <h3 class="truncate text-sm font-semibold text-slate-900">
                                                {{ $practicante['nombre'] }}
                                                {{ $practicante['apellidos'] }}
                                            </h3>

                                            <p class="mt-1 truncate text-xs text-slate-500">
                                                {{ $practicante['email'] }}
                                            </p>
                                        </div>

                                    </div>


                                    {{-- Estado --}}
                                    <div>
                                        @switch($practicante['estado_periodo'])

                                            @case('horas_completadas')
                                                <span class="inline-flex items-center gap-1.5 rounded-full bg-green-50 px-3 py-1.5 text-xs font-medium text-green-700">
                                                    <i class="fa-solid fa-circle-check"></i>
                                                    Horas completadas
                                                </span>
                                                @break

                                            @case('pendiente_revision')
                                                <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-3 py-1.5 text-xs font-medium text-amber-700">
                                                    <i class="fa-solid fa-clock-rotate-left"></i>
                                                    Pendiente de revisión
                                                </span>
                                                @break

                                            @case('fuera_de_periodo')
                                                <span class="inline-flex items-center gap-1.5 rounded-full bg-red-50 px-3 py-1.5 text-xs font-medium text-red-700">
                                                    <i class="fa-solid fa-circle-exclamation"></i>
                                                    Fuera de periodo
                                                </span>
                                                @break

                                            @default
                                                <span class="inline-flex items-center gap-1.5 rounded-full bg-blue-50 px-3 py-1.5 text-xs font-medium text-blue-700">
                                                    <i class="fa-solid fa-spinner"></i>
                                                    En periodo
                                                </span>

                                        @endswitch
                                    </div>

                                </div>


                                {{-- Fechas --}}
                                <div class="flex flex-wrap gap-x-6 gap-y-2 text-xs text-slate-500">

                                    <span>
                                        <i class="fa-regular fa-calendar-plus mr-1.5"></i>
                                        Inicio:
                                        <strong class="font-medium text-slate-700">
                                            {{ $practicante['fecha_inicio'] ?? 'No definido' }}
                                        </strong>
                                    </span>

                                    <span>
                                        <i class="fa-regular fa-calendar-check mr-1.5"></i>
                                        Fin:
                                        <strong class="font-medium text-slate-700">
                                            {{ $practicante['fecha_fin'] ?? 'No definido' }}
                                        </strong>
                                    </span>

                                    <span>
                                        <i class="fa-solid fa-calendar-day mr-1.5"></i>
                                        Faltas:
                                        <strong class="font-medium text-slate-700">
                                            {{ $practicante['dias_faltas'] }}
                                        </strong>
                                        <span class="text-slate-400">
                                            (justificadas: {{ $practicante['dias_justificados'] }})
                                        </span>
                                    </span>

                                    <span>
                                        <i class="fa-solid fa-arrows-right-left mr-1.5"></i>
                                        Ampliación sugerida:
                                        <strong class="font-medium text-slate-700">
                                            {{ $practicante['dias_ampliacion_recomendados'] }} días
                                        </strong>
                                    </span>

                                </div>


                                {{-- Barra de progreso --}}
                                <div>

                                    <div class="mb-2 flex items-center justify-between gap-3">

                                        <span class="text-xs font-medium text-slate-600">
                                            Cumplimiento de horas
                                            @if ($practicante['horas_completadas'])
                                                <span class="ml-1 rounded-full bg-green-100 px-2 py-0.5 text-[10px] font-semibold text-green-700">
                                                    {{ $practicante['horas_requeridas'] }}/{{ $practicante['horas_requeridas'] }} completadas
                                                </span>
                                            @endif
                                        </span>

                                        <span class="text-sm font-semibold tabular-nums text-slate-900">
                                            {{ number_format($practicante['porcentaje'], 2) }}%
                                        </span>

                                    </div>

                                    <div class="h-2.5 w-full overflow-hidden rounded-full bg-slate-100">

                                        <div
                                            class="h-full rounded-full transition-all duration-500
                                            {{ $practicante['horas_completadas'] ? 'bg-green-500' : ($practicante['estado_periodo'] === 'pendiente_revision' ? 'bg-amber-500' : 'bg-blue-600') }}"
                                            style="width: {{ min(100, max(0, $practicante['porcentaje'])) }}%">
                                        </div>

                                    </div>

                                </div>


                                {{-- Resumen de horas --}}
                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">

                                    <div class="rounded-lg bg-slate-50 p-3">
                                        <p class="text-xs text-slate-500">
                                            Horas acumuladas
                                        </p>

                                        <p class="mt-1 text-lg font-semibold tabular-nums text-slate-900">
                                            {{ $practicante['horas_acumuladas'] }}
                                            <span class="text-xs font-normal text-slate-500">h</span>
                                        </p>
                                    </div>

                                    <div class="rounded-lg bg-slate-50 p-3">
                                        <p class="text-xs text-slate-500">
                                            Horas restantes
                                        </p>

                                        <p class="mt-1 text-lg font-semibold tabular-nums text-slate-900">
                                            {{ $practicante['horas_restantes'] }}
                                            <span class="text-xs font-normal text-slate-500">h</span>
                                        </p>
                                    </div>

                                    <div class="rounded-lg bg-slate-50 p-3">
                                        <p class="text-xs text-slate-500">
                                            Meta de prácticas
                                        </p>

                                        <p class="mt-1 text-lg font-semibold tabular-nums text-slate-900">
                                            {{ $practicante['horas_requeridas'] }}
                                            <span class="text-xs font-normal text-slate-500">horas</span>
                                        </p>
                                    </div>

                                </div>

                                {{-- Ampliación del periodo (recomendación para el administrador) --}}
                                @if ($practicante['necesita_ampliacion'])
                                    <div x-data="{
                                        open: false,
                                        async confirmar(event) {
                                            const respuesta = await Swal.fire({
                                                title: '¿Ampliar el periodo?',
                                                text: 'Se actualizará la fecha de fin y la decisión quedará registrada en la auditoría.',
                                                icon: 'question',
                                                showCancelButton: true,
                                                confirmButtonText: 'Sí, ampliar',
                                                cancelButtonText: 'Cancelar',
                                                confirmButtonColor: '#020830',
                                            });

                                            if (respuesta.isConfirmed) {
                                                event.target.submit();
                                            }
                                        },
                                    }">

                                        <button
                                            type="button"
                                            @click="open = true"
                                            class="inline-flex w-fit items-center gap-2 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800 transition hover:bg-amber-100"
                                        >
                                            <i class="fa-solid fa-calendar-plus"></i>
                                            Ampliar fecha de fin
                                        </button>

                                        <x-modal x-show="open" x-transition x-cloak title="Ampliar periodo de prácticas">
                                            <form
                                                method="POST"
                                                action="{{ route('admin.users.ampliar-periodo', $practicante['email']) }}"
                                                @submit.prevent="confirmar($event)"
                                            >
                                                @csrf
                                                @method('PUT')

                                                <p class="mb-4 text-sm text-slate-600">
                                                    Practicante:
                                                    <strong class="text-slate-900">
                                                        {{ $practicante['nombre'] }} {{ $practicante['apellidos'] }}
                                                    </strong>
                                                </p>

                                                <p class="mb-4 rounded-lg bg-slate-50 p-3 text-sm text-slate-600">
                                                    Fecha de fin actual:
                                                    <strong class="text-slate-900">
                                                        {{ $practicante['fecha_fin'] ?? 'No definida' }}
                                                    </strong>
                                                    <br>
                                                    Días de ampliación sugeridos:
                                                    <strong class="text-slate-900">
                                                        {{ $practicante['dias_ampliacion_recomendados'] }}
                                                    </strong>
                                                </p>

                                                <div class="mb-4">
                                                    <label for="fecha_fin_{{ $practicante['id'] }}" class="mb-1 block text-sm font-medium text-slate-700">
                                                        Nueva fecha de fin
                                                    </label>
                                                    <x-input
                                                        id="fecha_fin_{{ $practicante['id'] }}"
                                                        type="date"
                                                        name="fecha_fin"
                                                        :value="$practicante['fecha_fin_original']"
                                                        :min="$practicante['fecha_fin_original']"
                                                        required
                                                    />
                                                    <x-input-error for="fecha_fin" />
                                                </div>

                                                <div class="mb-4">
                                                    <label for="motivo_{{ $practicante['id'] }}" class="mb-1 block text-sm font-medium text-slate-700">
                                                        Motivo de la ampliación
                                                    </label>
                                                    <textarea
                                                        id="motivo_{{ $practicante['id'] }}"
                                                        name="motivo"
                                                        rows="3"
                                                        required
                                                        maxlength="500"
                                                        placeholder="Ej. Se otorgan días adicionales por las faltas registradas"
                                                        class="block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:border-[#020830] focus:outline-none focus:ring-2 focus:ring-[#020830]/20"
                                                    ></textarea>
                                                    <x-input-error for="motivo" />
                                                </div>

                                                <div class="flex justify-end gap-2">
                                                    <x-button type="submit">Guardar ampliación</x-button>
                                                    <x-button-danger type="button" @click="open = false" class="bg-gray-500 hover:bg-gray-600">
                                                        Cancelar
                                                    </x-button-danger>
                                                </div>
                                            </form>
                                        </x-modal>
                                    </div>
                                @endif

                            </div>

                        </article>

                    @endforeach

                </div>

            @else

                {{-- Estado vacío --}}
                <div class="px-5 py-12 text-center">

                    <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                        <i class="fa-solid fa-users text-xl"></i>
                    </div>

                    <h3 class="mt-4 text-sm font-semibold text-slate-900">
                        No hay practicantes registrados
                    </h3>

                    <p class="mt-1 text-sm text-slate-500">
                        El seguimiento aparecerá aquí cuando registres practicantes.
                    </p>

                </div>

            @endif

        </section>

    </div>

</x-admin-layout>
