<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Shipping lanes between all countries for the tracking map.
 *
 * resources/data/sea.json holds the countries (ISO code, dial code, their ports; a landlocked country
 * uses the port of a neighbour), the ports, and the network of sea lanes. The route is the shortest way
 * over that network, so every pair of countries gets its own lane and its own ports on the way.
 */
class SeaRoute
{
    // A big port is on the way when the lane passes this close to it and calling there is only a small detour
    private const STOP_RADIUS_KM = 450;
    private const MAX_DETOUR_KM = 500;
    private const MIN_KM_BETWEEN_STOPS = 700;

    private static ?array $data = null;

    private static function data(): array
    {
        return self::$data ??= json_decode(file_get_contents(resource_path('data/sea.json')), true);
    }

    /** @return string[] names of all countries */
    public static function countries(): array
    {
        return array_keys(self::data()['countries']);
    }

    /** ISO 3166 two letter code, or null for an unknown country */
    public static function isoCode(?string $country): ?string
    {
        return self::data()['countries'][$country][0] ?? null;
    }

    /** @return array<string, array{code: string, dial: string}> */
    public static function dialCodes(): array
    {
        return array_map(fn ($c) => ['code' => strtolower($c[0]), 'dial' => $c[1]], self::data()['countries']);
    }

    /**
     * @return array{from: string, to: string, ports: array, path: array}|null  null when no sea transport is needed
     */
    public function between(?string $from, ?string $to): ?array
    {
        $start = self::data()['countries'][$from][2] ?? null;
        $end = self::data()['countries'][$to][2] ?? null;

        if (!$start || !$end) {
            return null;
        }

        // Shipments inside one country go from its second port to its main port
        $startPort = $from === $to ? ($start[1] ?? $start[0]) : $start[0];

        // Landlocked countries can share the port of a neighbour: then the goods travel by land
        if ($startPort === $end[0]) {
            return null;
        }

        return Cache::remember("sea-route:v2:{$startPort}:{$end[0]}", now()->addMonth(),
            fn () => $this->calculate($startPort, $end[0])) + ['from' => $from, 'to' => $to];
    }

    private function calculate(string $from, string $to): array
    {
        $path = $this->shortest($this->position($from), $this->position($to));
        $ports = [$from => 0];
        $sailed = [];   // the way up to the last port that was added
        $here = $from;

        // Add the big ports along the lane one by one and continue from there
        foreach ($this->portsNear($path, $from, $to) as $code) {
            $toPort = $this->shortest($this->position($here), $this->position($code));
            $onward = $this->shortest($this->position($code), $this->position($to));
            $lengths = array_map($this->length(...), [$toPort, $onward, $path]);

            if ($lengths[0] < self::MIN_KM_BETWEEN_STOPS || $lengths[1] < self::MIN_KM_BETWEEN_STOPS
                || $lengths[0] + $lengths[1] - $lengths[2] > self::MAX_DETOUR_KM) {
                continue;
            }

            array_push($sailed, ...array_slice($toPort, 0, -1));
            $ports[$code] = count($sailed);
            $path = $onward;
            $here = $code;
        }

        $path = [...$sailed, ...$path];
        $ports[$to] = count($path) - 1;

        // Keep the longitudes continuous, so a route over the Pacific does not jump from 180 to -180
        for ($i = 1; $i < count($path); $i++) {
            $path[$i][0] -= 360 * round(($path[$i][0] - $path[$i - 1][0]) / 360);
        }

        return ['ports' => array_map(function ($code, $point) {
            [$name, $country] = self::data()['ports'][$code];

            return compact('code', 'name', 'country', 'point');
        }, array_keys($ports), $ports), 'path' => $path];
    }

    private function position(string $port): array
    {
        return array_slice(self::data()['ports'][$port], 2, 2);
    }

    /** Codes of the big ports close to the path, in sailing order */
    private function portsNear(array $path, string $from, string $to): array
    {
        $near = [];
        foreach (self::data()['ports'] as $code => $port) {
            if (!$port[4] || $code === $from || $code === $to) {
                continue;
            }
            $distances = array_map(fn ($point) => $this->km($point, [$port[2], $port[3]]), $path);
            if (min($distances) <= self::STOP_RADIUS_KM) {
                $near[$code] = array_search(min($distances), $distances, true);
            }
        }
        asort($near);

        return array_keys($near);
    }

    private function length(array $path): float
    {
        $km = 0.0;
        for ($i = 1; $i < count($path); $i++) {
            $km += $this->km($path[$i - 1], $path[$i]);
        }

        return $km;
    }

    /** Dijkstra from point to point over the lanes; returns [longitude, latitude] points */
    private function shortest(array $from, array $to): array
    {
        $links = [];
        foreach (self::data()['lanes'] as $i => $lane) {
            $points = array_chunk($lane, 2);
            $a = implode(',', $points[0]);
            $b = implode(',', $points[count($points) - 1]);
            $km = 0.0;
            for ($p = 1; $p < count($points); $p++) {
                $km += $this->km($points[$p - 1], $points[$p]);
            }
            $links[$a][] = [$b, $km, $i, false];
            $links[$b][] = [$a, $km, $i, true];
        }

        $start = implode(',', $from);
        $goal = implode(',', $to);
        $best = [$start => 0.0];
        $previous = [];
        $queue = new \SplPriorityQueue();
        $queue->insert($start, 0);

        while (!$queue->isEmpty()) {
            $node = $queue->extract();
            if ($node === $goal) {
                break;
            }
            foreach ($links[$node] ?? [] as [$next, $km, $lane, $reversed]) {
                $total = $best[$node] + $km;
                if ($total < ($best[$next] ?? INF)) {
                    $best[$next] = $total;
                    $previous[$next] = [$node, $lane, $reversed];
                    $queue->insert($next, -$total);
                }
            }
        }

        $path = [$to];
        for ($node = $goal; $node !== $start; $node = $previous[$node][0]) {
            [, $lane, $reversed] = $previous[$node];
            $points = array_chunk(self::data()['lanes'][$lane], 2);
            array_unshift($path, ...array_slice($reversed ? array_reverse($points) : $points, 0, -1));
        }

        return $path;
    }

    private function km(array $a, array $b): float
    {
        $lat = deg2rad($b[1] - $a[1]);
        $lon = deg2rad($b[0] - $a[0]);
        $h = sin($lat / 2) ** 2 + cos(deg2rad($a[1])) * cos(deg2rad($b[1])) * sin($lon / 2) ** 2;

        return 12742 * asin(min(1, sqrt($h)));
    }
}
