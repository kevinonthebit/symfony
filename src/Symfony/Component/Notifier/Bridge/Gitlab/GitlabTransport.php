<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Component\Notifier\Bridge\Gitlab;

use Symfony\Component\Notifier\Exception\InvalidArgumentException;
use Symfony\Component\Notifier\Exception\RuntimeException;
use Symfony\Component\Notifier\Exception\TransportException;
use Symfony\Component\Notifier\Exception\UnsupportedMessageTypeException;
use Symfony\Component\Notifier\Message\ChatMessage;
use Symfony\Component\Notifier\Message\MessageInterface;
use Symfony\Component\Notifier\Message\SentMessage;
use Symfony\Component\Notifier\Transport\AbstractTransport;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * @author https://github.com/kevinonthebit
 *
 * @see https://docs.gitlab.com/api/issues/#create-an-issue
 */
final class GitlabTransport extends AbstractTransport
{
    protected const string HOST = 'gitlab.com';
    private const string PATH = '/api/v4';

    public function __construct(
        #[\SensitiveParameter] private string $accessToken,
        private string|int|null $projectId = null,
        ?HttpClientInterface $client = null,
        ?EventDispatcherInterface $dispatcher = null,
    ) {
        parent::__construct($client, $dispatcher);
    }

    public function __toString()
    {
        $options = array_filter(['project_id' => $this->projectId]);

        $query = $options
            ? '?'.http_build_query($options, '', '&')
            : '';

        return \sprintf('gitlab://%s%s', $this->getEndpoint().self::PATH, $query);
    }

    public function supports(MessageInterface $message): bool
    {
        return $message instanceof ChatMessage
            && (null === $message->getOptions() || $message->getOptions() instanceof GitlabOptions);
    }

    protected function doSend(MessageInterface $message): SentMessage
    {
        if (!$message instanceof ChatMessage) {
            throw new UnsupportedMessageTypeException(__CLASS__, ChatMessage::class, $message);
        }

        $payload = $message->getOptions()?->toArray() ?? [];

        if (!is_numeric($payload['id'])) {
            $payload['id'] ??= $this->projectId;
        }

        $payload['title'] ??= $message->getSubject();

        if (!isset($payload['description']) && '' !== $content = $message->getNotification()?->getContent() ?? '') {
            $payload['description'] = $content;
        }

        $this->validatePayload($payload);

        $path = "/projects/{$payload['id']}/issues";
        $response = null;

        try {
            $response = $this->request('POST', $path, $payload);
            $statusCode = $response->getStatusCode();
            $data = $response->toArray(false);
        } catch (ExceptionInterface $e) {
            if (null !== $response) {
                throw new TransportException($e->getMessage(), $response, 0, $e);
            }

            throw new RuntimeException($e->getMessage(), 0, $e);
        }

        if (400 <= $statusCode) {
            $errorMessage = \sprintf('Unable to create the GitLab issue (status code: %d)%s', $statusCode, $data['error'] ? ": \"{$data['error']}\"" : '');

            if (422 === $statusCode && \is_array($data['message'] ?? null)) {
                $invalidFields = [];
                foreach ($data['message'] as $field => $messages) {
                    $invalidFields[] = \sprintf('"%s" (errors: "%s")', $field, implode('", "', $messages) ?? '?');
                }

                $errorMessage .= '. Invalid fields: '.implode(', ', $invalidFields);
            }

            throw new TransportException($errorMessage.'.', $response);
        }

        $sentMessage = new SentMessage($message, (string) $this);
        $sentMessage->setMessageId($data['id']);

        return $sentMessage;
    }

    private function validatePayload(array $payload): void
    {
        if (!is_numeric($payload['id']) && !$payload['id']) {
            throw new InvalidArgumentException(\sprintf('The "%s" transport requires either the DSN "project_id" query parameter or the "%s" message options "projectId".', self::class, GitlabOptions::class));
        }

        $isNamespacedPath = preg_match('{^(?!\.\.?/)[\w.-]+/(?!\.\.?$)[\w.-]+$}', $payload['id']);

        if (!is_numeric($payload['id']) && !$isNamespacedPath) {
            throw new InvalidArgumentException(\sprintf('The GitLab project ID must be in the "namespace/project_path" format, "%s" given.', $payload['id']));
        }

        if (!is_numeric($payload['title']) && !$payload['title']) {
            throw new InvalidArgumentException(\sprintf('The "%s" transport requires either the "%s" message "subject" or the "%s" message options "title" to be a non-empty string.', self::class, ChatMessage::class, GitlabOptions::class));
        }
    }

    private function request(string $method, string $path, array $payload = []): ResponseInterface
    {
        $url = \sprintf('%s://%s%s', $this->getHttpScheme(), $this->getEndpoint().self::PATH, $path);

        $options = [
            /* @see https://docs.gitlab.com/api/rest/authentication/ */
            'auth_bearer' => $this->accessToken,
            'headers' => ['Accept' => 'application/json'],
            /* @see https://docs.gitlab.com/api/rest/#request-payload */
            'json' => $payload,
        ];

        return $this->client->request($method, $url, $options);
    }
}
