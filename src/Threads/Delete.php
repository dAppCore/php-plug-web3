<?php

declare(strict_types=1);

namespace Core\Plug\Web3\Threads;

use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\ManagesTokens;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Contract\Deletable;
use Core\Plug\Response;

/**
 * Threads post deletion.
 */
class Delete implements Deletable
{
    use BuildsResponse;
    use ManagesTokens;
    use UsesHttp;

    private const API_URL = 'https://graph.threads.net/v1.0';

    public function delete(string $id): Response
    {
        $response = $this->http()
            ->delete(self::API_URL."/{$id}", [
                'access_token' => $this->accessToken(),
            ]);

        return $this->fromHttp($response, fn () => [
            'deleted' => true,
        ]);
    }
}
