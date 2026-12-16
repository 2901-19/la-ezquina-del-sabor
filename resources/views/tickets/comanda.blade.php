<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Comanda #{{ $numero }}</title>
    @include('tickets._estilos')
</head>
<body>
    @include('tickets._documento', ['documento' => $documento])
    @include('tickets._acciones', ['imprimir' => $imprimir, 'usarBluetooth' => $usarBluetooth])
</body>
</html>
