<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Component\Notifier\Bridge\Gitlab\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Notifier\Bridge\Gitlab\GitlabOptions;
use Symfony\Component\Notifier\Bridge\Gitlab\GitlabTransport;
use Symfony\Component\Notifier\Exception\InvalidArgumentException;
use Symfony\Component\Notifier\Exception\TransportException;
use Symfony\Component\Notifier\Message\ChatMessage;
use Symfony\Component\Notifier\Message\DesktopMessage;
use Symfony\Component\Notifier\Message\EmailMessage;
use Symfony\Component\Notifier\Message\NullMessage;
use Symfony\Component\Notifier\Message\PushMessage;
use Symfony\Component\Notifier\Message\SmsMessage;
use Symfony\Component\Notifier\Notification\Notification;
use Symfony\Component\Notifier\Test\TransportTestCase;
use Symfony\Component\Notifier\Tests\Transport\DummyMessage;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * @author https://github.com/kevinonthebit
 */
final class GitlabTransportTest extends TransportTestCase
{
    public static function createTransport(?HttpClientInterface $client = null, string|int|null $projectId = null, ?string $host = null): GitlabTransport
    {
        return new GitlabTransport('access_token', $projectId, $client ?? new MockHttpClient())->setHost($host);
    }

    public static function toStringProvider(): iterable
    {
        yield [
            'gitlab://gitlab.com/api/v4',
            self::createTransport(),
        ];

        yield [
            'gitlab://gitlab.com/api/v4?project_id=123',
            self::createTransport(null, 123),
        ];

        yield [
            'gitlab://self-managed.com/api/v4?project_id=foo%2Fbar-baz',
            self::createTransport(null, 'foo/bar-baz', 'self-managed.com'),
        ];
    }

    public static function supportedMessagesProvider(): iterable
    {
        yield [new ChatMessage('Foo')];
        yield [new ChatMessage('Foo', new GitlabOptions())];
    }

    public static function unsupportedMessagesProvider(): iterable
    {
        yield [new DesktopMessage('Foo', 'Bar')];
        yield [new DummyMessage()];
        yield [new EmailMessage(new RawMessage('Foo'))];
        yield [new NullMessage(new DummyMessage())];
        yield [new PushMessage('Foo', 'Bar')];
        yield [new SmsMessage('Foo', 'Bar')];
    }

    #[DataProvider('messageProvider')]
    public function testSend(ChatMessage $message, array $expected)
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($expected) {
            $this->assertSame('POST', $method);
            $this->assertSame("https://gitlab.com/api/v4/projects/{$expected['id']}/issues", $url);

            $headers = $options['headers'];
            $this->assertContains('Authorization: Bearer access_token', $headers);
            $this->assertContains('Accept: application/json', $headers);
            $this->assertContains('Content-Type: application/json', $headers);

            $actualBody = json_decode($options['body'], true);
            $this->assertSame($expected['title'], $actualBody['title']);

            $keys = ['id', 'assignee_id', 'assignee_ids', 'confidential', 'created_at', 'description', 'discussion_to_resolve', 'due_date', 'epic_id', 'iid', 'issue_type', 'labels', 'merge_request_to_resolve_discussions_of', 'milestone_id', 'milestone', 'severity', 'start_date', 'weight'];
            foreach ($keys as $key) {
                \array_key_exists($key, $expected)
                    ? $this->assertSame($expected[$key], $actualBody[$key])
                    : $this->assertArrayNotHasKey($key, $actualBody);
            }

            return new MockResponse('{"id":"1"}');
        });

        $transport = $this->createTransport($client, 456);
        $sentMessage = $transport->send($message);

        $this->assertSame('1', $sentMessage->getMessageId());
    }

    public static function messageProvider(): iterable
    {
        yield 'Message options: all with the project ID.' => [
            new ChatMessage('Qux', new GitlabOptions()
                ->setProjectId(0)
                ->setTitle('A')
                ->setAssigneeId(1)
                ->setAssigneeIds(['C', 'D'])
                ->setConfidential(true)
                ->setCreatedAt('2026-12-24T00:00:00Z')
                ->setDescription('E')
                ->setDiscussionToResolve('F')
                ->setDueDate('2026-12-25')
                ->setEpicId(2)
                ->setIid(3)
                ->setIssueType('G')
                ->setLabels('H,I')
                ->setMergeRequestToResolveDiscussionsOf(4)
                ->setMilestoneId(5)
                ->setMilestone('J')
                ->setSeverity('K')
                ->setStartDate('2026-12-25')
                ->setWeight(6),
            ),
            [
                'id' => 0,
                'title' => 'A',
                'assignee_id' => 1,
                'assignee_ids' => ['C', 'D'],
                'confidential' => true,
                'created_at' => '2026-12-24T00:00:00Z',
                'description' => 'E',
                'discussion_to_resolve' => 'F',
                'due_date' => '2026-12-25',
                'epic_id' => 2,
                'iid' => 3,
                'issue_type' => 'G',
                'labels' => 'H,I',
                'merge_request_to_resolve_discussions_of' => 4,
                'milestone_id' => 5,
                'milestone' => 'J',
                'severity' => 'K',
                'start_date' => '2026-12-25',
                'weight' => 6,
            ],
        ];

        yield 'Message: title. Message options: project URL-encoded path, assignee IDs as an integer, and internal ID as a string.' => [
            new ChatMessage('Qux', new GitlabOptions()
                ->setProjectId('foo/bar-baz')
                ->setAssigneeIds(7)
                ->setIid('Three'),
            ),
            [
                'id' => 'foo/bar-baz',
                'title' => 'Qux',
                'assignee_ids' => 7,
                'iid' => 'Three',
            ],
        ];

        yield 'Message: title. Message options: project ID.' => [
            new ChatMessage('Qux', new GitlabOptions()->setProjectId(0)),
            [
                'id' => 0,
                'title' => 'Qux',
            ],
        ];

        yield 'DSN query parameters: project ID. Message: title. Message options: empty.' => [
            new ChatMessage('Qux', new GitlabOptions()),
            [
                'id' => 456,
                'title' => 'Qux',
            ],
        ];

        yield 'DSN query parameters: project ID. Message: title. Message options: none.' => [
            new ChatMessage('Qux'),
            [
                'id' => 456,
                'title' => 'Qux',
            ],
        ];

        yield 'DSN query parameters: project ID. Notification: title and description.' => [
            ChatMessage::fromNotification(new Notification('Foobar', ['chat/gitlab'])->content('Boom')),
            [
                'id' => 456,
                'title' => 'Foobar',
                'description' => 'Boom',
            ],
        ];

        yield 'DSN query parameters: project ID. Notification: description. Message options: milestone.' => [
            ChatMessage::fromNotification(new Notification('Foobar', ['chat/gitlab'])->content('Boom'))->options(new GitlabOptions()->setMilestone('J')),
            [
                'id' => 456,
                'title' => 'Foobar',
                'description' => 'Boom',
                'milestone' => 'J',
            ],
        ];
    }

    #[DataProvider('errorProvider')]
    public function testSendWithErrorResponseThrowsTransportException(int $statusCode, string $errorMessage, ?array $errors = [])
    {
        $client = new MockHttpClient(new MockResponse(json_encode($errors), ['http_code' => $statusCode]));
        $transport = $this->createTransport($client);

        $this->expectException(TransportException::class);
        $this->expectExceptionMessageIs($errorMessage);

        $options = new GitlabOptions()->setProjectId(0);
        $transport->send(new ChatMessage('Qux', $options));
    }

    public static function errorProvider(): iterable
    {
        yield [400, 'Unable to create the GitLab issue (status code: 400).'];
        yield [422, 'Unable to create the GitLab issue (status code: 422).'];
        yield [422, 'Unable to create the GitLab issue (status code: 422): "Foo".', ['error' => 'Foo']];
        yield [422, 'Unable to create the GitLab issue (status code: 422). Invalid fields: "title" (errors: "Foo", "Bar"), "milestone" (errors: "Baz").', ['message' => ['title' => ['Foo', 'Bar'], 'milestone' => ['Baz']]]];
    }

    #[DataProvider('invalidRepositoryProvider')]
    public function testSendWithInvalidProjectIdFromDsnQueryParametersThrows(string $projectId)
    {
        $transport = $this->createTransport(new MockHttpClient(), $projectId);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs(\sprintf('The GitLab project ID must be in the "namespace/project_path" format, "%s" given.', $projectId));

        $transport->send(new ChatMessage('Baz'));
    }

    #[DataProvider('invalidRepositoryProvider')]
    public function testSendWithInvalidProjectIdFromMessageOptionsThrows(string $projectId)
    {
        $transport = $this->createTransport(new MockHttpClient());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs(\sprintf('The GitLab project ID must be in the "namespace/project_path" format, "%s" given.', $projectId));

        $transport->send(new ChatMessage('Baz', new GitlabOptions()->setProjectId($projectId)));
    }

    public static function invalidRepositoryProvider(): iterable
    {
        yield ['foo'];
        yield ['foo/bar/baz'];
        yield ['foo/../../user'];
        yield ['../foo'];
        yield ['foo/..'];
        yield ['foo bar/baz'];
    }

    #[DataProvider('invalidMessageProvider')]
    public function testSendWithNoTitleThrows(ChatMessage $message)
    {
        $transport = $this->createTransport(new MockHttpClient(), null, 'foo/bar');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs(\sprintf('The "%s" transport requires either the "%s" message "subject" to be a non-empty string or the "%s" message options "title" to be an integer or a non-empty string.', GitlabTransport::class, ChatMessage::class, GitlabOptions::class));

        $transport->send($message);
    }

    public static function invalidMessageProvider(): iterable
    {
        yield [new ChatMessage('')];
        yield [new ChatMessage('', new GitlabOptions())];
        yield [new ChatMessage('', new GitlabOptions()->setTitle(''))];
        yield [ChatMessage::fromNotification(new Notification())];
    }
}
