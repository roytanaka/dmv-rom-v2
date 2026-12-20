<?php

namespace App\Models\Scopes;

use App\Models\FeedbackCommentImage;
use App\Models\FeedbackItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Each app reads only its own side of the shared feedback database (#1186, ADR-0035 §8).
 * Beta (production) and staging write to the same database, and a Beta item's message and
 * screenshots show real Member data, so production loads only production items and every
 * other environment loads everything else.
 *
 * It is a global scope, not a policy check, because staging's demo logins are shared and
 * super-tier passes every policy through `Gate::before`: a row from the other side must
 * never load at all, so route binding, the Feedback page, the downloads and the MCP tools
 * all answer 404 or leave it out. On a FeedbackItem it reads the item's `environment`; on a
 * screenshot, comment, comment image or Follower it asks for an item that passes the same
 * scope.
 */
class FeedbackEnvironmentScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (! $model instanceof FeedbackItem) {
            $builder->whereHas($model instanceof FeedbackCommentImage ? 'feedbackComment' : 'feedbackItem');

            return;
        }

        $column = $model->qualifyColumn('environment');

        app()->isProduction()
            ? $builder->where($column, 'production')
            : $builder->where($column, '!=', 'production');
    }
}
