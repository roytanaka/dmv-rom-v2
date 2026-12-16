<?php

namespace App\Mcp\Tools;

use App\Actions\SwitchFlag;
use App\Enums\FlagSwitchChannel;
use App\Support\Flags\FlagTarget;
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
 * for the Members of Groups by name, through {@see SwitchFlag}, the same path as
 * `flags:switch`. Exactly one of the three, so a forgotten list never switches everyone. The
 * switch is logged with channel = mcp and the token owner's email as the actor.
 */
#[Name('switch_flag')]
#[Description('Switch one Feature flag on or off. Give exactly one target: everyone (true), members (a list of Member emails) or groups (a list of Group names). Off for everyone also clears the named Members and Groups. Every switch is logged under the token owner.')]
class SwitchFeatureFlag extends Tool
{
    public function handle(Request $request, SwitchFlag $switchFlag): Response|ResponseFactory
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

        $flag = $validated['flag'];

        try {
            $target = FlagTarget::exactlyOne(
                (bool) ($validated['everyone'] ?? false),
                array_values($validated['members'] ?? []),
                array_values($validated['groups'] ?? []),
            );
            $switch = $switchFlag->handle($flag, $validated['state'] === 'on', $target, $request->user()->email, FlagSwitchChannel::Mcp);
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

        return Response::make([Response::text("{$flag} is now {$validated['state']} for {$target->describe()}.")])->withStructuredContent($data);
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
