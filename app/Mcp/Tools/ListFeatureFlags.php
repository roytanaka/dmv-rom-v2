<?php

namespace App\Mcp\Tools;

use App\Support\Flags\Flags;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * List the Feature flags (ADR-0042 §11, #1088): each flag's name, cleanup issue and who it is
 * on for. The same state as `flags:list` and the Flag status page ({@see Flags::states()}).
 */
#[Name('list_flags')]
#[Description('List the Feature flags. Each entry has the flag name, its cleanup issue number, and who it is on for: everyone (true or false), members (emails) and groups (Group names).')]
#[IsReadOnly]
class ListFeatureFlags extends Tool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        $data = ['flags' => array_map(fn (array $flag) => [
            'name' => $flag['name'],
            'cleanup_issue' => $flag['cleanupIssue'],
            'everyone' => $flag['everyone'],
            'members' => $flag['members'],
            'groups' => $flag['groups'],
        ], Flags::states())];

        return Response::make([
            Response::text(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
        ])->withStructuredContent($data);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
