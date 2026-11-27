@php
    $rolActual = old('rol', $user->getRoleNames());
@endphp

<x-admin-layout>

    <x-header>
        Editar Usuario
    </x-header>

    <div class="w-full rounded-xl border border-slate-200 bg-white shadow-sm">

        <form
            method="POST"
            action="{{ route('admin.users.update', $user) }}"
            x-data="{
                open: @js($rolActual),
                dni: @js(old('dni', $user->dni)),
                consultandoDni: false,
                mensajeDni: '',
                datosDniEncontrados: false,
                async consultarDni() {
                    if (!/^\d{8}$/.test(this.dni)) {
                        this.mensajeDni = 'Ingresa un DNI válido de 8 dígitos.';
                        this.datosDniEncontrados = false;
                        return;
                    }

                    this.consultandoDni = true;
                    this.mensajeDni = 'Consultando DNI...';
                    this.datosDniEncontrados = false;

                    try {
                        const url = @js(route('admin.users.dni.consultar', ['dni' => '__DNI__'])).replace('__DNI__', this.dni);
                        const respuesta = await fetch(url, { headers: { Accept: 'application/json' } });
                        const resultado = await respuesta.json();

                        if (!respuesta.ok || !resultado.success) {
                            throw new Error(resultado.message || 'No se pudo consultar el DNI.');
                        }

                        this.$refs.nombre.value = resultado.data.nombres;
                        this.$refs.apellidos.value = resultado.data.apellidos;
                        this.datosDniEncontrados = true;
                        this.mensajeDni = 'Datos encontrados. Verifícalos antes de guardar.';
                    } catch (error) {
                        this.mensajeDni = error.message || 'No se pudo consultar el DNI.';
                    } finally {
                        this.consultandoDni = false;
                    }
                }
            }"
        >
            @csrf
            @method('PUT')

            <div class="space-y-8 p-5 sm:p-6">

                <p class="text-sm text-slate-500">
                    Los campos marcados con <span class="font-semibold text-red-600">*</span> son obligatorios.
                </p>

                {{-- Datos personales --}}
                <fieldset>
                    <legend class="mb-4 w-full border-b border-slate-100 pb-2 text-base font-semibold text-slate-900">
                        Datos personales
                    </legend>

                    <div class="grid grid-cols-1 gap-x-4 gap-y-5 sm:grid-cols-3">
                        <div>
                            <label for="dni" class="mb-1 block text-sm font-medium text-slate-700">
                                DNI <span class="text-red-600">*</span>
                            </label>
                            <x-input
                                id="dni"
                                name="dni"
                                value="{{ old('dni', $user->dni) }}"
                                placeholder="Ej. 44556677"
                                inputmode="numeric"
                                maxlength="8"
                                pattern="[0-9]{8}"
                                x-model="dni"
                                x-on:input="$el.value = $el.value.replace(/\D/g, '').slice(0, 8); dni = $el.value; mensajeDni = ''; datosDniEncontrados = false"
                            />
                            <x-input-error for="dni" />
                            <button
                                type="button"
                                @click="consultarDni"
                                :disabled="consultandoDni || !/^\d{8}$/.test(dni)"
                                class="mt-2 inline-flex items-center gap-2 rounded-lg border border-[#020830] px-3 py-1.5 text-xs font-semibold text-[#020830] transition-colors hover:bg-[#020830] hover:text-white disabled:cursor-not-allowed disabled:opacity-40"
                            >
                                <span x-show="!consultandoDni">Consultar DNI</span>
                                <span x-show="consultandoDni" x-cloak>Consultando...</span>
                            </button>
                            <p
                                x-show="mensajeDni"
                                x-text="mensajeDni"
                                x-cloak
                                class="mt-1 text-xs"
                                :class="datosDniEncontrados ? 'text-green-600' : 'text-red-600'"
                                aria-live="polite"
                            ></p>
                        </div>

                        <div>
                            <label for="nombre" class="mb-1 block text-sm font-medium text-slate-700">
                                Nombre <span class="text-red-600">*</span>
                            </label>
                            <x-input id="nombre" name="nombre" value="{{ old('nombre', $user->nombre) }}" placeholder="Ej. Juan Carlos" x-ref="nombre" />
                            <x-input-error for="nombre" />
                        </div>

                        <div>
                            <label for="email" class="mb-1 block text-sm font-medium text-slate-700">
                                Correo electrónico <span class="text-red-600">*</span>
                            </label>
                            <x-input id="email" type="email" name="email" value="{{ old('email', $user->email) }}" placeholder="correo@empresa.com" />
                            <x-input-error for="email" />
                        </div>
                        <div>
                            <label for="apellidos" class="mb-1 block text-sm font-medium text-slate-700">
                                Apellidos <span class="text-red-600">*</span>
                            </label>
                            <x-input id="apellidos" name="apellidos" value="{{ old('apellidos', $user->apellidos) }}" placeholder="Perez Gomez" x-ref="apellidos" />
                            <x-input-error for="apellidos" />
                        </div>
                    </div>
                </fieldset>

                {{-- Acceso al sistema --}}
                <fieldset>
                    <legend class="mb-4 w-full border-b border-slate-100 pb-2 text-base font-semibold text-slate-900">
                        Acceso al sistema
                    </legend>

                    <div class="grid grid-cols-1 gap-x-4 gap-y-5 sm:grid-cols-2">
                        <div>
                            <label for="rol" class="mb-1 block text-sm font-medium text-slate-700">
                                Rol <span class="text-red-600">*</span>
                            </label>
                            <x-select id="rol" name="rol" x-model="open">
                                <option value="" disabled {{ $rolActual ? '' : 'selected' }}>
                                    Selecciona un rol
                                </option>
                                <option value="admin" {{ $rolActual == 'admin' ? 'selected' : '' }}>
                                    Admin
                                </option>
                                <option value="practicante" {{ $rolActual == 'practicante' ? 'selected' : '' }}>
                                    Practicante
                                </option>
                            </x-select>
                            <x-input-error for="rol" />
                        </div>

                        <div>
                            <label for="password" class="mb-1 block text-sm font-medium text-slate-700">
                                Contraseña <span class="font-normal text-slate-400">(opcional)</span>
                            </label>
                            <x-input id="password" type="password" name="password" placeholder="Dejar en blanco para no cambiarla" />
                            <x-input-error for="password" />
                        </div>
                    </div>
                </fieldset>

                {{-- Datos de practicante (solo si el rol es Practicante) --}}
                <fieldset x-show="open == 'practicante'" x-cloak>
                    <legend class="mb-4 w-full border-b border-slate-100 pb-2 text-base font-semibold text-slate-900">
                        Datos del practicante
                    </legend>

                    <div class="grid grid-cols-1 gap-x-4 gap-y-5 sm:grid-cols-2">
                        <div>
                            <label for="discord_id" class="mb-1 block text-sm font-medium text-slate-700">
                                Discord ID <span class="text-red-600">*</span>
                            </label>
                            <x-input id="discord_id" name="discord_id" value="{{ old('discord_id', $user->discord_id) }}" placeholder="Ej. 123456789012345678" />
                            <x-input-error for="discord_id" />
                        </div>

                        <div>
                            <label for="area_id" class="mb-1 block text-sm font-medium text-slate-700">
                                Área <span class="text-red-600">*</span>
                            </label>
                            <x-select-search
                                id="area_id"
                                name="area_id"
                                :options="$areas->pluck('nombre', 'id')"
                                :value="old('area_id', $user->area_id)"
                                placeholder="Selecciona un área"
                                search-placeholder="Buscar área..."
                            />
                            <x-input-error for="area_id" />
                        </div>

                        <div>
                            <label for="fecha_inicio" class="mb-1 block text-sm font-medium text-slate-700">
                                Fecha de inicio de prácticas
                            </label>
                            <x-input id="fecha_inicio" type="date" name="fecha_inicio"
                                value="{{ old('fecha_inicio', $user->fecha_inicio?->format('Y-m-d')) }}" />
                            <x-input-error for="fecha_inicio" />
                        </div>

                        <div>
                            <label for="fecha_fin" class="mb-1 block text-sm font-medium text-slate-700">
                                Fecha de finalización
                            </label>
                            <x-input id="fecha_fin" type="date" name="fecha_fin"
                                value="{{ old('fecha_fin', $user->fecha_fin?->format('Y-m-d')) }}" />
                            <x-input-error for="fecha_fin" />
                        </div>

                        <div>
                            <label for="horas_requeridas" class="mb-1 block text-sm font-medium text-slate-700">
                                Horas requeridas
                            </label>
                            <x-input id="horas_requeridas" type="number" name="horas_requeridas"
                                value="{{ old('horas_requeridas', $user->horas_requeridas ?: 360) }}" min="1" step="1" />
                            <x-input-error for="horas_requeridas" />
                        </div>
                    </div>
                </fieldset>
            </div>

            {{-- Acciones --}}
            <div class="flex flex-col-reverse gap-3 rounded-b-xl border-t border-slate-100 bg-slate-50 px-5 py-4 sm:flex-row sm:justify-end sm:px-6">
                <a href="{{ route('admin.users.index') }}"
                   class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-5 py-2.5 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#020830]/30">
                    Cancelar
                </a>
                <x-button type="submit">
                    Guardar cambios
                </x-button>
            </div>

        </form>

    </div>
</x-admin-layout>
