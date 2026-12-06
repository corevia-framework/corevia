<?php
declare(strict_types=1);
namespace Corevia\Cli;
use Corevia\Auth\{AdminAccounts, AdminRepository, Gate, IdentityStore};

/** Local operator commands: no HTTP authority bypass or implicit schema/account setup. */
final readonly class AdminUsers
{
    public function __construct(private string $base) {}
    public function run(string $command, array $options): array
    {
        $status = (new AdminInstaller($this->base))->status();
        if (!$status['installed']) {
            throw new \LogicException(
                'Admin installation is incomplete or missing. Run admin:status, then admin:install with verified private credentials.'
            );
        }
        if (
            $command === 'admin:user:create' &&
            (!isset($options['roles']) || $options['roles'] === '')
        ) {
            throw new \InvalidArgumentException(
                'Choose existing roles explicitly with --roles=role[,role].'
            );
        }
        $runtime = null;
        try {
            $runtime = (new Console($this->base))->bootstrap();
            if (!isset($runtime['router'])) {
                throw new \LogicException(
                    'Admin user commands require an HTTP-capable web/api/full profile and installed admin routes.'
                );
            }
            $runtime['router']->routes();
            $container = $runtime['app']->container;
            $accounts = new AdminAccounts(
                $container->get(IdentityStore::class),
                $container->get(AdminRepository::class),
                $container->get(Gate::class)
            );
            return match ($command) {
                'admin:user:list' => $accounts->listing($options),
                'admin:user:status' => $accounts->status(
                    $options['email'] ??
                        throw new \InvalidArgumentException('Provide --email=address.')
                ),
                'admin:user:unlock' => $accounts->unlock(
                    $options['email'] ??
                        throw new \InvalidArgumentException('Provide --email=address.')
                ),
                'admin:user:create' => $accounts->create(
                    PrivateInput::read(
                        $options,
                        [
                            'name' => 'Administrator name',
                            'email' => 'Administrator email',
                            'password' => 'Administrator password'
                        ],
                        confirm: !isset($options['credentials-file']) &&
                            !isset($options['credentials-stdin'])
                    ),
                    explode(
                        ',',
                        $options['roles'] ??
                            throw new \InvalidArgumentException(
                                'Choose existing roles with --roles=role[,role].'
                            )
                    )
                ),
                'admin:user:reset-password' => $this->reset($accounts, $options),
                default => throw new \InvalidArgumentException('Unknown admin user command.')
            };
        } catch (\PDOException) {
            throw new \RuntimeException(
                'Admin storage is unavailable. Verify the configured connection and schema using admin:status, doctor and migration:status; no tables are created by user commands.'
            );
        } finally {
            if ($runtime !== null) {
                $runtime['app']->shutdown();
            }
        }
    }
    private function reset(AdminAccounts $accounts, array $options): array
    {
        $email =
            $options['email'] ?? throw new \InvalidArgumentException('Provide --email=address.');
        // Check identity before prompting for a secret; never create accounts during recovery.
        if (!$accounts->status($email)['admin_member']) {
            throw new \LogicException(
                'This identity is not an admin member. Password recovery does not grant membership.'
            );
        }
        return $accounts->resetPassword(
            $email,
            PrivateInput::read(
                $options,
                ['password' => 'New password'],
                confirm: !isset($options['credentials-file']) &&
                    !isset($options['credentials-stdin'])
            )
        );
    }
}
