<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';

const form = useForm({
    email: 'admin@nandeiru.com',
    password: 'password',
    remember: true,
});

const submit = () => {
    form.post('/login', {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <div class="min-h-screen bg-[#F5F5F5] flex flex-col justify-center items-center p-4">
        <Head title="Iniciar Sesión" />

        <div class="w-full max-w-md">
            <!-- Brand Badge -->
            <div class="text-center mb-8">
                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-[#221BE7] text-white font-bold text-2xl mb-3 shadow-none">
                    ÑI
                </div>
                <h1 class="text-2xl font-bold tracking-tight text-[#1A1A1A]">
                    Sistema Ñande Irũ
                </h1>
                <p class="text-sm text-[#757575] mt-1">
                    Centro de Alineación, Balanceo y Gomería
                </p>
            </div>

            <!-- Login Card -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white p-8 text-[#1A1A1A] shadow-none">
                <h2 class="text-lg font-semibold mb-6">Iniciar Sesión</h2>

                <form @submit.prevent="submit" class="space-y-4">
                    <div>
                        <label for="email" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1.5">
                            Usuario o Correo Electrónico
                        </label>
                        <input
                            id="email"
                            v-model="form.email"
                            type="text"
                            required
                            autofocus
                            autocomplete="username"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2.5 text-sm text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            placeholder="admin@nandeiru.com o tu usuario"
                        />
                        <p v-if="form.errors.email" class="mt-1.5 text-xs text-red-600 font-medium">
                            {{ form.errors.email }}
                        </p>
                    </div>

                    <div>
                        <label for="password" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1.5">
                            Contraseña
                        </label>
                        <input
                            id="password"
                            v-model="form.password"
                            type="password"
                            required
                            autocomplete="current-password"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2.5 text-sm text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            placeholder="••••••••"
                        />
                        <p v-if="form.errors.password" class="mt-1.5 text-xs text-red-600 font-medium">
                            {{ form.errors.password }}
                        </p>
                    </div>

                    <div class="flex items-center justify-between pt-2">
                        <label class="flex items-center gap-2 cursor-pointer select-none">
                            <input
                                v-model="form.remember"
                                type="checkbox"
                                class="h-4 w-4 rounded border-[#B1B1B1] text-[#221BE7] focus:ring-[#221BE7]"
                            />
                            <span class="text-xs text-[#757575]">Recordar mi sesión</span>
                        </label>
                    </div>

                    <div class="pt-2">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="w-full rounded-xl bg-[#221BE7] py-2.5 px-4 text-sm font-semibold text-white transition-colors hover:bg-[#1a14b5] focus:outline-none focus:ring-2 focus:ring-[#221BE7] focus:ring-offset-2 disabled:opacity-50"
                        >
                            {{ form.processing ? 'Ingresando...' : 'Entrar al Sistema' }}
                        </button>
                    </div>
                </form>
            </div>

            <p class="text-center text-xs text-[#757575] mt-6">
                Acceso exclusivo para personal autorizado del taller.
            </p>
        </div>
    </div>
</template>
