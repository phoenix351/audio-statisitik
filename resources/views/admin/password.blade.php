@extends('layouts.app')

@section('title', 'Ubah Password Admin - Audio Statistik')

@section('content')
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <!-- Header -->
        <div class="mb-8 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-3xl font-bold text-gray-900">Ubah Password Admin</h1>
                <p class="text-gray-600 mt-2">
                    Perbarui kata sandi akun admin <span class="font-medium text-gray-900">{{ auth()->user()->email }}</span>
                </p>
            </div>
            <a href="{{ route('admin.dashboard') }}"
                class="inline-flex items-center px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 font-medium rounded-lg transition-colors hover-sound self-start sm:self-auto">
                <i class="fas fa-arrow-left mr-2" aria-hidden="true"></i>Kembali ke Dashboard
            </a>
        </div>

        @if (session('success'))
            <div class="mb-6 bg-green-50 border border-green-200 rounded-lg p-4" role="alert">
                <div class="flex">
                    <i class="fas fa-check-circle text-green-400 mr-3 mt-1" aria-hidden="true"></i>
                    <div class="text-sm text-green-800">{{ session('success') }}</div>
                </div>
            </div>
        @endif

        @if ($errors->any())
            <div class="mb-6 bg-red-50 border border-red-200 rounded-lg p-4" role="alert">
                <div class="flex">
                    <i class="fas fa-exclamation-circle text-red-400 mr-3 mt-1" aria-hidden="true"></i>
                    <div>
                        <h3 class="text-sm font-medium text-red-800">Terjadi kesalahan:</h3>
                        <ul class="mt-2 text-sm text-red-700 space-y-1 list-disc list-inside">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        @endif

        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 sm:p-8">
            <form method="POST" action="{{ route('admin.password.update') }}" class="space-y-6">
                @csrf
                @method('PUT')

                <div>
                    <label for="current_password" class="block text-sm font-medium text-gray-700 mb-2">
                        Kata Sandi Saat Ini
                    </label>
                    <div class="relative">
                        <input id="current_password" name="current_password" type="password"
                            autocomplete="current-password" required
                            class="appearance-none block w-full px-4 py-3 pl-10 pr-10 border {{ $errors->has('current_password') ? 'border-red-400 focus:ring-red-500 focus:border-red-500' : 'border-gray-300 focus:ring-blue-500 focus:border-blue-500' }} placeholder-gray-500 text-gray-900 rounded-lg focus:outline-none focus:ring-2"
                            placeholder="Masukkan kata sandi saat ini">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <i class="fas fa-lock text-gray-400" aria-hidden="true"></i>
                        </div>
                        <button type="button" data-toggle-password="current_password"
                            class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-gray-600"
                            aria-label="Tampilkan atau sembunyikan kata sandi saat ini">
                            <i class="fas fa-eye" aria-hidden="true"></i>
                        </button>
                    </div>
                    @error('current_password')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password" class="block text-sm font-medium text-gray-700 mb-2">
                        Kata Sandi Baru
                    </label>
                    <div class="relative">
                        <input id="password" name="password" type="password"
                            autocomplete="new-password" required minlength="8"
                            class="appearance-none block w-full px-4 py-3 pl-10 pr-10 border {{ $errors->has('password') ? 'border-red-400 focus:ring-red-500 focus:border-red-500' : 'border-gray-300 focus:ring-blue-500 focus:border-blue-500' }} placeholder-gray-500 text-gray-900 rounded-lg focus:outline-none focus:ring-2"
                            placeholder="Minimal 8 karakter">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <i class="fas fa-key text-gray-400" aria-hidden="true"></i>
                        </div>
                        <button type="button" data-toggle-password="password"
                            class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-gray-600"
                            aria-label="Tampilkan atau sembunyikan kata sandi baru">
                            <i class="fas fa-eye" aria-hidden="true"></i>
                        </button>
                    </div>
                    <p class="mt-1 text-xs text-gray-500">Gunakan minimal 8 karakter dan berbeda dari kata sandi saat ini.</p>
                    @error('password')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password_confirmation" class="block text-sm font-medium text-gray-700 mb-2">
                        Konfirmasi Kata Sandi Baru
                    </label>
                    <div class="relative">
                        <input id="password_confirmation" name="password_confirmation" type="password"
                            autocomplete="new-password" required minlength="8"
                            class="appearance-none block w-full px-4 py-3 pl-10 pr-10 border border-gray-300 placeholder-gray-500 text-gray-900 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                            placeholder="Ulangi kata sandi baru">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <i class="fas fa-check-double text-gray-400" aria-hidden="true"></i>
                        </div>
                        <button type="button" data-toggle-password="password_confirmation"
                            class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-gray-600"
                            aria-label="Tampilkan atau sembunyikan konfirmasi kata sandi baru">
                            <i class="fas fa-eye" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>

                <div class="pt-2 flex items-center justify-end gap-3">
                    <a href="{{ route('admin.dashboard') }}"
                        class="px-4 py-2.5 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg transition-colors">
                        Batal
                    </a>
                    <button type="submit"
                        class="inline-flex items-center px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-lg focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors hover-sound">
                        <i class="fas fa-save mr-2" aria-hidden="true"></i>
                        Simpan Password Baru
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('[data-toggle-password]').forEach(function(button) {
                button.addEventListener('click', function() {
                    const input = document.getElementById(button.getAttribute('data-toggle-password'));
                    const icon = button.querySelector('i');
                    if (!input || !icon) return;

                    const isHidden = input.type === 'password';
                    input.type = isHidden ? 'text' : 'password';
                    icon.classList.toggle('fa-eye', !isHidden);
                    icon.classList.toggle('fa-eye-slash', isHidden);
                });
            });
        });
    </script>
@endpush
