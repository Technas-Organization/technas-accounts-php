<?php
// AGENTS.md et llms.txt suivent le code : ce sont les fichiers que lisent les agents de code des clients.
// Un appel public ajouté au SDK et oublié dans AGENTS.md échoue ici, comme une erreur du contrat non expliquée.

declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $prefix = 'Technas\\Accounts\\';
    if (str_starts_with($class, $prefix)) {
        require __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    }
});

$root = dirname(__DIR__);
$contract = json_decode((string) file_get_contents($root . '/contract/accounts-contract.v1.json'), true, 512, JSON_THROW_ON_ERROR);
$composer = json_decode((string) file_get_contents($root . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
$count = 0;
$check = static function (bool $ok, string $what) use (&$count): void {
    $count++;
    if (!$ok) {
        fwrite(STDERR, "FAILED: $what\n");
        exit(1);
    }
};

// Les appels publics, lus dans les classes elles-mêmes.
$calls = ['$accounts->config('];
foreach (['users' => Technas\Accounts\Users::class, 'roles' => Technas\Accounts\Roles::class, 'tokens' => Technas\Accounts\Tokens::class] as $group => $class) {
    foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), '__')) {
            $calls[] = '$accounts->' . $group . '->' . $method->getName() . '(';
        }
    }
}
$check(count($calls) >= 11 && in_array('$accounts->users->setRoles(', $calls, true) && in_array('$accounts->tokens->verify(', $calls, true), 'the guard sees the public calls');
$check(method_exists(Technas\Accounts\TechnasAccounts::class, 'config'), 'config() exists');

$codes = array_map(static fn (array $e): string => $e['body']['code'], $contract['errors']);
$check(count($codes) >= 6, 'the contract lists its errors');
$major = 'technas/accounts:^' . implode('.', array_slice(explode('.', ltrim((string) ($composer['version'] ?? '0.1.0'), 'v')), 0, 2));

foreach (['AGENTS.md', 'llms.txt'] as $file) {
    $text = (string) file_get_contents($root . '/' . $file);
    foreach ($calls as $call) {
        $check(str_contains($text, $call), "$file names $call");
    }
    foreach ($codes as $code) {
        $check(str_contains($text, '`' . $code . '`'), "$file explains $code");
    }
    $check(str_contains($text, $major), "$file installs $major");
}

$agents = (string) file_get_contents($root . '/AGENTS.md');
$check(preg_match_all('/^### [1-5]\. /m', $agents) === 5, 'five recipes');
$check(str_contains($agents, 'aucun appel pour supprimer un compte'), 'says what the package does not do');

echo "OK ($count checks)\n";
