GitLab Notifier
===============

Provides GitLab [Issues](https://docs.gitlab.com/api/issues/#create-an-issue) integration for Symfony Notifier.

DSN example
-----------

```bash
# Default host with a project ID.
GITLAB_DSN=gitlab://ACCESS_TOKEN@default?project_id=PROJECT_ID

# Default host with a project URL-encoded path.
GITLAB_DSN=gitlab://ACCESS_TOKEN@default?project_id=NAMESPACE/PROJECT_PATH

# Custom host.
GITLAB_DSN=gitlab://ACCESS_TOKEN@custom.com?project_id=PROJECT_ID
```

where:
- `ACCESS_TOKEN` is an [OAuth 2.0 token](https://docs.gitlab.com/api/rest/authentication/#oauth-20-tokens) or a [personal, project , and group access token](https://docs.gitlab.com/api/rest/authentication/#personal-project-and-group-access-tokens),
- `PROJECT_ID` is the project global ID where to create the issue (optional when set with the message options),
- `NAMESPACE/PROJECT_PATH` is the project [URL-encoded path](https://docs.gitlab.com/api/rest/#namespaced-paths) where to create the issue (optional when set with the message options).

Each message creates an issue. A notification sent to the `chat/gitlab` channel creates an issue with its subject as the title and its content as the description.

Adding Options to a Chat Message
--------------------------------

With a GitLab message, you can use the `GitlabOptions` class to set the fields of the issue:

```php
use Symfony\Component\Notifier\Bridge\Gitlab\GitlabOptions;
use Symfony\Component\Notifier\Message\ChatMessage;

$chatMessage = new ChatMessage('Payment service unavailable');

$options = new GitlabOptions()
    // Required.
    ->setProjectId('')
    ->setTitle('')
    // Optional.
    ->setAssigneeId('')
    ->setAssigneeIds('')
    ->setConfidential(true)
    ->setCreatedAt('2026-12-24T00:00:00Z')
    ->setDescription('Logs')
    ->setDiscussionToResolve('')
    ->setDueDate('2026-12-25')
    ->setEpicId(0)
    ->setIid('')
    ->setIssueType('')
    ->setLabels('')
    ->setMergeRequestToResolveDiscussionsOf(0)
    ->setMilestoneId(0)
    ->setMilestone('')
    ->setSeverity('')
    ->setStartDate('2026-12-25')
    ->setWeight(0);

$chatMessage->options($options);

$chatter->send($chatMessage);
```
