<?php

namespace Paymenter\Extensions\Others\BloxentIdentity;

use App\Jobs\Server\CreateJob;
use Closure;
use Illuminate\Contracts\Bus\Dispatcher;
use ReflectionProperty;

/** Stands before the work of the shop: a server that has to wait is not made yet. */
final class Hold
{
    public function handle(mixed $job, Closure $next): mixed
    {
        if ($job instanceof CreateJob && Checks::holds($job->service, (bool) $job->sendNotification)) {
            return null;
        }

        return $next($job);
    }

    /** Others may stand there too, so ours is added to what is there. */
    public static function stand(): void
    {
        app()->afterResolving(Dispatcher::class, fn (Dispatcher $bus) => self::join($bus));
        app()->resolved(\Illuminate\Bus\Dispatcher::class) && self::join(app(Dispatcher::class));
    }

    private static function join(Dispatcher $bus): void
    {
        $now = property_exists($bus, 'pipes') ? (new ReflectionProperty($bus, 'pipes'))->getValue($bus) : [];
        in_array(self::class, $now, true) || $bus->pipeThrough([...$now, self::class]);
    }
}
