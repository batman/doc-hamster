<?php

declare(strict_types=1);

namespace App\Domain\Assistant;

use App\Domain\Org\BelongsToOrg;
use App\Domain\Org\OrgScope;
use App\Modules\ModuleConnections;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An assistant's proposal (D-040, "Empfehlungskachel"): it changes nothing until a person takes it over. Kinds and
 * their payload: link {transaction_id, document_id}, unlink {transaction_id, document_id} (A52), move {document_id,
 * folder_id}, duplicate {keep_id, remove_id} (A56: links, confirmed values, note and folder go to the kept one),
 * delete {document_id} (Papierkorb only), shrink {document_id}, straighten {document_id, angle, cx, cy, w, h}
 * (Straightener), correct {document_id, property, value} (value "" clears it, A52), title {document_id, title} (A52),
 * setting {setting}. The same open proposal exists once (fingerprint). A51: sure = the assistant is sure (null: it
 * did not say); docHamster's own proposals (A49, A50) carry no assistant name.
 *
 * @property string $id
 * @property string $org_id
 * @property string $kind
 * @property array<string, string> $payload
 * @property string|null $reason
 * @property bool|null $sure
 * @property string $fingerprint
 * @property string $status open|accepted|rejected|failed|withdrawn
 * @property string|null $result what happened when it was taken over (or why not)
 * @property string|null $assistant the connection's name ("Claude")
 * @property string|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 */
final class Proposal extends Model
{
    use BelongsToOrg;
    use HasUlids;

    public const LINK = 'link';

    public const UNLINK = 'unlink';

    public const TITLE = 'title';

    public const MOVE = 'move';

    public const DUPLICATE = 'duplicate';

    public const DELETE = 'delete';

    public const SHRINK = 'shrink';

    public const STRAIGHTEN = 'straighten';

    public const CORRECT = 'correct';

    public const SETTING = 'setting';

    /** Point 45, A110: an uploaded file lies in the Papierkorb – bring it back into the Posteingang. */
    public const RESTORE = 'restore';

    /** Point 33, A88: folders – {name, parent_id?, document_ids?} / {folder_id, name} / {folder_id, parent_id?} / {folder_id}. */
    public const FOLDER_CREATE = 'folder_create';

    public const FOLDER_RENAME = 'folder_rename';

    public const FOLDER_MOVE = 'folder_move';

    public const FOLDER_DELETE = 'folder_delete';

    /** In this order on the page. */
    public const KINDS = [self::LINK, self::UNLINK, self::MOVE, self::FOLDER_CREATE, self::FOLDER_RENAME, self::FOLDER_MOVE, self::FOLDER_DELETE, self::DUPLICATE, self::DELETE, self::RESTORE, self::STRAIGHTEN, self::SHRINK, self::CORRECT, self::TITLE, self::SETTING];

    /** Which right of the door each kind needs. */
    public const RIGHT = [
        self::LINK => AssistantAccess::PROPOSE_LINK, self::UNLINK => AssistantAccess::PROPOSE_LINK, self::MOVE => AssistantAccess::PROPOSE_MOVE, self::TITLE => AssistantAccess::PROPOSE_CORRECT,
        self::DUPLICATE => AssistantAccess::PROPOSE_CLEANUP, self::DELETE => AssistantAccess::PROPOSE_CLEANUP,
        self::SHRINK => AssistantAccess::PROPOSE_SHRINK, self::STRAIGHTEN => AssistantAccess::PROPOSE_STRAIGHTEN, self::CORRECT => AssistantAccess::PROPOSE_CORRECT,
        self::SETTING => AssistantAccess::PROPOSE_SETTINGS, self::RESTORE => AssistantAccess::UPLOAD,
        self::FOLDER_CREATE => AssistantAccess::PROPOSE_FOLDERS, self::FOLDER_RENAME => AssistantAccess::PROPOSE_FOLDERS,
        self::FOLDER_MOVE => AssistantAccess::PROPOSE_FOLDERS, self::FOLDER_DELETE => AssistantAccess::PROPOSE_FOLDERS,
    ];

    /** Point 83: the core kinds and those of the started modules ("m_…"), in this order on the page. */
    /** @return list<string> */
    public static function kinds(): array
    {
        return [...self::KINDS, ...array_keys(app(ModuleConnections::class)->proposalKinds)];
    }

    /**
     * Point 83: a module's kind, null for the core's or when its module is not started.
     *
     * @return array{module: string, label: string, tile: string, icon: string, values: callable, apply: callable}|null
     */
    public static function module(string $kind): ?array
    {
        return str_starts_with($kind, 'm_') ? (app(ModuleConnections::class)->proposalKinds[$kind] ?? null) : null;
    }

    /** The kind's name (filter, Logbuch) – a module's from the module, a gone module's as "Modul". */
    public static function label(string $kind): string
    {
        return str_starts_with($kind, 'm_') ? (self::module($kind)['label'] ?? (string) __('proposals.kinds.module')) : (string) __('proposals.kinds.'.$kind);
    }

    /** The tile's heading. */
    public static function tile(string $kind): string
    {
        return str_starts_with($kind, 'm_') ? (self::module($kind)['tile'] ?? (string) __('proposals.kinds.module')) : (string) __('proposals.tile.'.$kind);
    }

    /** The settings an assistant may propose to switch on. */
    public const SETTINGS = ['optimize_on'];

    public const OPEN = 'open';

    public const WITHDRAWN = 'withdrawn';

    protected $table = 'assistant_proposals';

    protected $fillable = ['org_id', 'kind', 'payload', 'reason', 'sure', 'fingerprint', 'status', 'result', 'assistant', 'decided_by', 'decided_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['payload' => 'array', 'sure' => 'boolean', 'decided_at' => 'datetime'];
    }

    /**
     * Files a proposal unless the same one is open already.
     *
     * @param  array<string, string>  $payload
     * @return array{self, bool} the proposal and whether it is new
     */
    public static function file(string $kind, array $payload, ?string $reason, ?string $assistant, ?bool $sure = null, ?string $orgId = null): array
    {
        ksort($payload);
        $fingerprint = self::fingerprint($kind, $payload);
        // A job (A49, A50) names its organisation; a request has the active one.
        $query = static fn () => $orgId === null ? self::query() : self::query()->withoutGlobalScope(OrgScope::class)->where('org_id', $orgId);
        // Point 49, A136: a duplicate pair is one proposal whichever way round it is named.
        $prints = $kind === self::DUPLICATE ? self::pairPrints($payload['keep_id'] ?? '', $payload['remove_id'] ?? '') : [$fingerprint];
        $open = $query()->whereIn('fingerprint', $prints)->where('status', self::OPEN)->first();
        if ($open !== null) {
            return [$open, false];
        }

        return [$query()->create([
            'org_id' => $orgId,
            'kind' => $kind, 'payload' => $payload, 'fingerprint' => $fingerprint, 'status' => self::OPEN,
            'reason' => $reason === null ? null : mb_substr(trim($reason), 0, 2000), 'assistant' => $assistant, 'sure' => $sure,
        ]), true];
    }

    /** @param  array<string, string>  $payload */
    private static function fingerprint(string $kind, array $payload): string
    {
        ksort($payload);

        return hash('sha256', $kind.'|'.json_encode($payload));
    }

    /**
     * Both fingerprints of a duplicate pair (A keeps/B goes and the other way round).
     *
     * @return list<string>
     */
    public static function pairPrints(string $a, string $b): array
    {
        return [self::fingerprint(self::DUPLICATE, ['keep_id' => $a, 'remove_id' => $b]), self::fingerprint(self::DUPLICATE, ['keep_id' => $b, 'remove_id' => $a])];
    }

    /**
     * A straighten proposal's numbers.
     *
     * @return array{float, array{cx: float, cy: float, w: float, h: float}|null}
     */
    public function straightening(): array
    {
        $p = $this->payload;
        $num = static fn (string $key): ?float => is_numeric($p[$key] ?? null) ? (float) $p[$key] : null;
        $box = $num('cx') !== null && $num('cy') !== null && $num('w') !== null && $num('h') !== null
            ? ['cx' => (float) $num('cx'), 'cy' => (float) $num('cy'), 'w' => (float) $num('w'), 'h' => (float) $num('h')] : null;

        return [(float) ($num('angle') ?? 0.0), $box];
    }
}
