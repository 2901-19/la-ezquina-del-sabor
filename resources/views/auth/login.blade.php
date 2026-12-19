<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <title>Iniciar sesión — {{ $negocio['nombre'] ?? 'La Esquina del Sabor' }}</title>
    @vite('resources/css/app.css')
</head>
<body class="login-page">
    <main class="login-shell">
        <section class="login-brand" aria-label="{{ $negocio['nombre'] ?? 'La Esquina del Sabor' }}">
            <div class="login-brand-top">
                <span class="login-logo" aria-hidden="true"><i class="bi bi-shop"></i></span>
                <span class="login-eyebrow">Sistema de gestión</span>
            </div>

            <div class="login-brand-copy">
                <h1 class="login-title">{{ $negocio['nombre'] ?? 'La Esquina del Sabor' }}</h1>
                <p class="login-tagline">Calor, orden y sabor: la cocina que nunca se detiene.</p>
            </div>

            <ul class="login-brand-foot" aria-label="Módulos del sistema">
                <li>Comandas</li>
                <li>Cocina</li>
                <li>Caja</li>
            </ul>
        </section>

        <section class="login-card">
            <div class="login-card-head">
                <div class="page-eyebrow">Acceso</div>
                <h2>Bienvenido</h2>
                <p class="login-card-sub">Inicia sesión para continuar.</p>
            </div>

            @if ($errors->any())
                <div class="login-alert" role="alert">
                    <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                    <div>
                        <strong>No pudimos iniciar sesión</strong>
                        <span>{{ $errors->first() }}</span>
                    </div>
                </div>
            @endif

            <form id="loginForm" action="{{ route('login.post') }}" method="POST">
                @csrf

                <div class="login-field">
                    <label for="username" class="form-label-brand">Usuario</label>
                    <div class="login-input-wrap">
                        <i class="bi bi-person" aria-hidden="true"></i>
                        <input
                            id="username"
                            class="input-brand login-input @error('username') is-invalid @enderror"
                            type="text"
                            name="username"
                            value="{{ old('username') }}"
                            placeholder="Tu usuario"
                            required
                            autofocus
                            autocomplete="username"
                            aria-invalid="{{ $errors->has('username') ? 'true' : 'false' }}"
                        >
                    </div>
                </div>

                <div class="login-field">
                    <label for="password" class="form-label-brand">Contraseña</label>
                    <div class="login-input-wrap">
                        <i class="bi bi-lock" aria-hidden="true"></i>
                        <input
                            id="password"
                            class="input-brand login-input login-input-password"
                            type="password"
                            name="password"
                            placeholder="••••••••"
                            required
                            autocomplete="current-password"
                        >
                        <button
                            type="button"
                            class="login-toggle"
                            id="togglePassword"
                            aria-label="Mostrar contraseña"
                            aria-pressed="false"
                        >
                            <i class="bi bi-eye" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn-primary-brand login-submit" id="loginSubmit">
                    <span class="login-submit-label">Iniciar sesión</span>
                    <i class="bi bi-arrow-right" aria-hidden="true"></i>
                    <span class="login-spinner" aria-hidden="true"></span>
                </button>
            </form>
        </section>
    </main>

    <script>
        (function () {
            var password = document.getElementById('password');
            var toggle = document.getElementById('togglePassword');
            var form = document.getElementById('loginForm');
            var submit = document.getElementById('loginSubmit');

            if (password && toggle) {
                toggle.addEventListener('click', function () {
                    var mostrar = password.type === 'password';
                    password.type = mostrar ? 'text' : 'password';
                    toggle.setAttribute('aria-label', mostrar ? 'Ocultar contraseña' : 'Mostrar contraseña');
                    toggle.setAttribute('aria-pressed', mostrar ? 'true' : 'false');
                    toggle.querySelector('i').className = mostrar ? 'bi bi-eye-slash' : 'bi bi-eye';
                    password.focus();
                });
            }

            if (form && submit) {
                form.addEventListener('submit', function () {
                    submit.disabled = true;
                    submit.classList.add('is-loading');
                });
            }
        })();
    </script>
</body>
</html>
