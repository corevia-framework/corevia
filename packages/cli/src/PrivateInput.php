<?php
declare(strict_types=1);
namespace Corevia\Cli;

/** Bounded private input shared by local CLI operations; secrets never enter argv/output. */
final class PrivateInput
{
    public static function read(array $options, array $prompts, bool $confirm = false): array
    {
        if (isset($options['credentials-file'], $options['credentials-stdin'])) {
            throw new \InvalidArgumentException('Choose one private credential input.');
        }
        if (isset($options['credentials-file'])) {
            $path = $options['credentials-file'];
            if (
                !is_file($path) ||
                is_link($path) ||
                filesize($path) > 8192 ||
                !is_readable($path)
            ) {
                throw new \InvalidArgumentException(
                    'Use a readable, regular private JSON credential file <=8KiB.'
                );
            }
            if (PHP_OS_FAMILY !== 'Windows' && (fileperms($path) & 0077) !== 0) {
                throw new \InvalidArgumentException(
                    'Credential file permissions must be 600 (or stricter).'
                );
            }
            $wire = file_get_contents($path);
        } elseif (isset($options['credentials-stdin'])) {
            $wire = fgets(STDIN, 8193);
            if ($wire === false || strlen($wire) > 8192) {
                throw new \InvalidArgumentException(
                    'Provide one bounded JSON credential object on standard input.'
                );
            }
        } else {
            if (!function_exists('stream_isatty') || !stream_isatty(STDIN)) {
                throw new \InvalidArgumentException(
                    'Use --credentials-stdin or --credentials-file with private JSON; never pass passwords as CLI arguments.'
                );
            }
            $input = [];
            foreach ($prompts as $key => $prompt) {
                fwrite(STDOUT, $prompt . ($key === 'password' ? ' (hidden)' : '') . ': ');
                $input[$key] =
                    $key === 'password' ? self::secret() : trim((string) fgets(STDIN, 513));
            }
            if ($confirm) {
                fwrite(STDOUT, 'Confirm password (hidden): ');
                $input['password_confirmation'] = self::secret();
            }
            return $input;
        }
        $object = json_decode((string) $wire, false, 8, JSON_THROW_ON_ERROR);
        if (!($object instanceof \stdClass)) {
            throw new \InvalidArgumentException('Private credentials must be a JSON object.');
        }
        return (array) $object;
    }

    private static function secret(): string
    {
        if (PHP_OS_FAMILY === 'Windows') {
            if (!function_exists('proc_open')) {
                throw new \LogicException(
                    'Secure terminal input requires proc_open; use private stdin or file input.'
                );
            }
            // ReadKey(true) suppresses echo; the password travels only through this private pipe.
            $script =
                '$ErrorActionPreference="Stop"; [Console]::OutputEncoding=New-Object Text.UTF8Encoding($false); $b=New-Object Text.StringBuilder; while($true){$k=[Console]::ReadKey($true); if($k.Key -eq "Enter"){break}; if($k.Key -eq "Backspace"){if($b.Length -gt 0){[void]$b.Remove($b.Length-1,1)}} elseif(-not [char]::IsControl($k.KeyChar)){[void]$b.Append($k.KeyChar)}; if($b.Length -gt 72){throw "Password exceeds the supported bound."}}; [Console]::Out.Write($b.ToString())';
            $pipes = [];
            $process = proc_open(
                ['powershell.exe', '-NoProfile', '-NonInteractive', '-Command', $script],
                [0 => STDIN, 1 => ['pipe', 'w'], 2 => STDERR],
                $pipes
            );
            if (!is_resource($process)) {
                throw new \LogicException(
                    'Secure terminal input unavailable; use private stdin or file input.'
                );
            }
            $password = stream_get_contents($pipes[1], 257);
            fclose($pipes[1]);
            $exit = proc_close($process);
            fwrite(STDOUT, "\n");
            if ($exit !== 0 || !is_string($password) || strlen($password) > 256) {
                throw new \LogicException(
                    'Secure terminal input failed; use private stdin or file input.'
                );
            }
        } else {
            if (!function_exists('exec')) {
                throw new \LogicException(
                    'Secure terminal input requires terminal control; use private stdin or file input.'
                );
            }
            $before = [];
            $code = 0;
            exec('stty -g', $before, $code);
            if ($code !== 0 || !isset($before[0])) {
                throw new \LogicException(
                    'Secure terminal input unavailable; use private stdin or file input.'
                );
            }
            $silenced = [];
            $status = 0;
            exec('stty -echo', $silenced, $status);
            if ($status !== 0) {
                throw new \LogicException(
                    'Cannot disable terminal echo; use private stdin or file input.'
                );
            }
            try {
                $password = rtrim((string) fgets(STDIN, 256), "\r\n");
            } finally {
                exec('stty ' . escapeshellarg($before[0]));
                fwrite(STDOUT, "\n");
            }
        }
        return $password;
    }
}
