<?php

namespace App\Enums;

/**
 * Why a place was not accepted. A fixed list, so that two moderators say the same thing in the same words, the owner
 * knows what to correct and the rejections can be counted. Anything else goes in the comment, under "Other".
 */
enum RejectionReason: string
{
    case Duplicate = 'duplicate';
    case WrongLocation = 'wrong_location';
    case NotSuitable = 'not_suitable';
    case PrivateProperty = 'private_property';
    case Closed = 'closed';
    case InsufficientInfo = 'insufficient_info';
    case InappropriateContent = 'inappropriate_content';
    case NotAllowed = 'not_allowed';
    case Other = 'other';

    /**
     * The name in the language being used.
     */
    public function label(): string
    {
        return __("rejection_reasons.$this->value");
    }

    /**
     * "Other" says nothing by itself, so it needs the comment.
     */
    public function requiresComment(): bool
    {
        return $this === self::Other;
    }

    /**
     * For a dropdown: the stored value mapped to its name in the language being used.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $reason) => [$reason->value => $reason->label()])->all();
    }
}
