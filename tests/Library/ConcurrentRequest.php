<?php

namespace App\Tests\Library;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Assert;

/**
 * Une requête à l'API jouée dans un autre processus PHP (concurrent-request.php), avec sa propre connexion à la base :
 * elle peut attendre un verrou que le test tient, ce qu'un seul processus ne saurait pas montrer.
 */
final class ConcurrentRequest
{
    /**
     * @param resource $process
     * @param resource $stdout
     * @param resource $stderr
     */
    private function __construct(private $process, private $stdout, private $stderr)
    {
    }

    /**
     * @param array<mixed>|null $json corps JSON ; la requête porte le jeton d'écriture
     */
    public static function start(string $method, string $path, ?array $json = null): self
    {
        $process = proc_open(
            [\PHP_BINARY, __DIR__.'/concurrent-request.php', $method, $path, null === $json ? '' : json_encode($json, \JSON_THROW_ON_ERROR)],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            \dirname(__DIR__, 2),
            ['APP_ENV' => 'test'] + getenv(),
        );
        Assert::assertIsResource($process);

        return new self($process, $pipes[1], $pipes[2]);
    }

    /**
     * Vrai dès qu'une session attend un verrou tenu par $connection, tant que le processus tourne (10 s au plus).
     * pg_blocking_pids() ne garde que les sessions bloquées par celle du test : une attente de verrou ailleurs dans
     * l'instance (autre base, autre job) ne compte pas. pg_locks, et non pg_stat_activity : celle-ci est figée
     * pour toute la transaction du test, qui ne verrait jamais le processus arriver.
     */
    public function waitsForALock(Connection $connection): bool
    {
        for ($i = 0; $i < 200 && proc_get_status($this->process)['running']; ++$i) {
            if ((int) $connection->fetchOne('SELECT COUNT(*) FROM pg_locks WHERE NOT granted AND pg_backend_pid() = ANY(pg_blocking_pids(pid))') > 0) {
                return true;
            }
            usleep(50_000);
        }

        return false;
    }

    /**
     * @return array{int, array<mixed>} statut HTTP et corps décodé
     */
    public function finish(): array
    {
        $output = (string) stream_get_contents($this->stdout);
        $errors = (string) stream_get_contents($this->stderr);
        fclose($this->stdout);
        fclose($this->stderr);
        proc_close($this->process);

        $result = json_decode($output, true);
        Assert::assertIsArray($result, 'Sortie du processus : '.$output.$errors);
        Assert::assertIsInt($result['status'] ?? null);
        Assert::assertIsArray($result['body'] ?? []);

        return [$result['status'], $result['body'] ?? []];
    }
}
