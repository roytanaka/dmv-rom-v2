<?php

namespace App\Mcp\Tools;

use App\Actions\SwitchFlag as SwitchFlagAction;
use App\Enums\FlagSwitchChannel;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

/**
 * Switch a Feature flag on or off (ADR-0042 §11, #1088) for everyone, for Members by email, or
 * for the Members of Groups by name, through {@see SwitchFlagAction}, the same path as
 * `flags:switch`. Exactly one of the three, so a forgotten list never switches everyone. The
 * switch is logged with channel = mcp and the token owner's email as the actor.
 */
#[Name('switch_flag')]
#[Description('Switch one Feature flag on or off. Give exactly one target: everyone (true), members (a list of Member emails) or groups (a list of Group names). Off for everyone also clears the named Members and Groups. Every switch is logged under the token owner.')]
class SwitchFlag extends Tool
{
    public function handle(Request $request, SwitchFlagAction $switchFlag): Response|ResponseFactory
    {
        $validated = $request->validate([
            'flag' => ['required', 'string'],
            'state' => ['required', 'string', 'in:on,off'],
            'everyone' => ['nullable', 'boolean'],
            'members' => ['nullable', 'array'],
            'members.*' => ['string'],
            'groups' => ['nullable', 'array'],
            'groups.*' => ['string'],
        ]);

        $everyone = (bool) ($validated['everyone'] ?? false);
        $emails = array_values($validated['members'] ?? []);
        $groups = array_values($validated['groups'] ?? []);

        if (count(array_filter([$everyone, $emails !== [], $groups !== []])) !== 1) {
            return Response::error('Give exactly one of everyone (true), members (emails) or groups (Group names).');
        }

        $flag = $validated['flag'];
        $on = $validated['state'] === 'on';

        try {
            $switch = $switchFlag->handle($flag, $on, $emails, $request->user()->email, FlagSwitchChannel::Mcp, $groups);
        } catch (InvalidArgumentException $e) {
            return Response::error($e->getMessage());
        }

        $data = [
            'flag' => $switch->flag,
            'on' => $switch->on,
            'scope' => $switch->scope,
            'members' => $switch->emails ?? [],
            'groups' => $switch->groups ?? [],
        ];

        $who = match (true) {
            $everyone => 'everyone',
            $groups !== [] => 'the Groups '.implode(', ', $groups),
            default => implode(', ', $emails),
        };

        return Response::make([Response::text("{$flag} is now {$validated['state']} for {$who}.")])->withStructuredContent($data);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'flag' => $schema->string()->description('The flag name, as list_flags gives it.')->required(),
            'state' => $schema->string()->enum(['on', 'off'])->description('Switch the flag on or off.')->required(),
            'everyone' => $schema->boolean()->description('True to switch the flag for everyone.'),
            'members' => $schema->array()->items($schema->string())->description('Switch for the Members with these emails.'),
            'groups' => $schema->array()->items($schema->string())->description('Switch for the Members of the Groups with these names.'),
        ];
    }
}
