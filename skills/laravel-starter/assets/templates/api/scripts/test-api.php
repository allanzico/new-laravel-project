<?php

use App\Models\User;

require __DIR__.'/local.php';
[, $host, $proxy] = $argv;
verify(config('app.url') === 'https://'.$host && (bool) filter_var($proxy, FILTER_VALIDATE_IP), 'local target');

function callApi(string $path, int $status, string $token = '', string $method = 'GET', ?array $data = null): array
{
    global $host,$proxy;
    $curl = curl_init("https://$host$path");
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_RESOLVE => ["$host:443:$proxy"], CURLOPT_CAINFO => '/tmp/local-ca.crt',
        CURLOPT_TIMEOUT => 25, CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json', 'Authorization: Bearer '.$token],
    ]);
    if ($data !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($data));
    }
    $body = curl_exec($curl);
    $actual = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    verify($actual === $status, "$method $path expected $status received $actual ".curl_error($curl));

    return json_decode($body ?: '{}', true, flags: JSON_THROW_ON_ERROR);
}

$password = bin2hex(random_bytes(22));
$user = User::factory()->create(['password' => $password]);
try {
    callApi('/api/v1/me', 401);
    $result = callApi('/api/v1/tokens', 201, '', 'POST', ['email' => $user->email, 'password' => $password, 'device' => 'acceptance', 'abilities' => ['profile']]);
    $token = $result['data']['token'];
    verify(callApi('/api/v1/me', 200, $token)['data']['id'] === $user->id, 'resource');
    callApi('/api/v1/files', 403, $token);
    callApi('/api/v1/tokens/current', 204, $token, 'DELETE');
    callApi('/api/v1/me', 401, $token);
    verify(isset(callApi('/docs/api.json', 200)['paths']['/v1/me']), 'Scramble resource');
    echo "PASS HTTPS API auth, abilities, revocation and OpenAPI\n";
} finally {
    $user->tokens()->delete();
    $user->delete();
}
