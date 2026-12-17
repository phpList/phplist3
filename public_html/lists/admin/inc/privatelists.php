<?php

/**
 * Pure helpers deciding how private lists are treated on the preferences page.
 */

/**
 * Whether a subscriber may be (re)subscribed to a list when saving their preferences.
 * Public lists are always allowed. A private list is only allowed when private lists are
 * shown on the preference page and the subscriber was already on it before the save.
 *
 * @param bool  $isPrivate
 * @param bool  $showPrivateLists     value of PREFERENCEPAGE_SHOW_PRIVATE_LISTS
 * @param int   $listid
 * @param int[] $existingPrivateLists private lists the subscriber was on before the save
 *
 * @return bool
 */
function canSaveListSubscription($isPrivate, $showPrivateLists, $listid, array $existingPrivateLists)
{
    if (!$isPrivate) {
        return true;
    }

    return (bool) $showPrivateLists && in_array((int) $listid, $existingPrivateLists, true);
}

/**
 * Whether a list may be displayed on the preferences page.
 * Private lists are only shown to subscribers who are already on them.
 *
 * @param bool       $isPrivate
 * @param string|int $listid
 * @param int[]      $subscribedLists lists the subscriber is on (only filled when private lists are shown)
 *
 * @return bool
 */
function canShowList($isPrivate, $listid, array $subscribedLists)
{
    return !$isPrivate || in_array((int) $listid, $subscribedLists, true);
}
