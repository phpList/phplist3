<?php

if (!defined('PHPLISTINIT')) {
    //	print backtrace();
    echo 'Invalid Request';
    exit;
}

function accessLevel($page)
{
    global $tables, $access_levels;
    if (!empty($GLOBALS['firsttime']) || !empty($_SESSION['firstinstall'])) {
      return 'all';
    }

    if (isSuperUser()) {
        return 'all';
    }
    if (!isset($_SESSION['adminloggedin'])) {
        return "none";
    }
    if (!is_array($_SESSION['logindetails'])) {
        return "none";
    }

    //# for non-supers we only allow owner views
    //# this is likely to need tweaking
    return 'owner';
}

function requireAccessLevel($page, $level)
{
    $adminlevel = accessLevel($page);

    return $adminlevel == $level;
}

/**
 * Whether the current admin may run a file from the actions/ directory.
 *
 * Both action dispatchers (index.php and pageaction.php) must call this before including an action.
 * An action is available to admins who can open the page it belongs to. Actions that are not listed
 * are refused for anyone but super users, so a new action file has to be added here to be usable.
 *
 * @param string $action name of the action file, without path and extension
 *
 * @return bool
 */
function checkActionAccess($action)
{
    // action => page that controls the access to it, or false for super users only
    static $actionPages = array(
        // the session and interface of the admin, for everyone who is logged in
        'getservertime'       => 'home',
        'hidenote'            => 'home',
        'initlanguage'        => 'home',
        'keepalive'           => 'home',
        'markread'            => 'home',
        'shownotes'           => 'home',
        // lists
        'addlist'             => 'editlist',
        'listmembercount'     => 'list',
        // subscribers
        'bounces'             => 'user',
        'campaigns'           => 'user',
        'subscription'        => 'user',
        'user'                => 'user',
        'export'              => 'export',
        'import'              => 'import',
        'import1'             => 'import1',
        'import2'             => 'import2',
        'importsimple'        => 'importsimple',
        'listbounces'         => 'listbounces',
        // campaigns
        'addemail'            => 'send',
        'checkurl'            => 'send',
        'generatetext'        => 'send',
        'generatetextpreview' => 'send',
        'storemessage'        => 'send',
        'msgsent'             => 'messages',
        'msgstatus'           => 'messages',
        'viewtemplate'        => 'viewtemplate',
        // statistics
        'domainbounces'       => 'domainstats',
        'domainstats'         => 'domainstats',
        'mclicks'             => 'mclicks',
        'msgbounces'          => 'msgbounces',
        'mviews'              => 'mviews',
        'statsoverview'       => 'statsoverview',
        // settings
        'configure'           => 'configure',
        'plugins'             => 'plugins',
        // system wide
        'bounce'              => false,
        'mergeduplicatelists' => false,
        'processqueue'        => false,
        'reconcileusers'      => false,
        'removeemptylists'    => false,
        'updatetranslation'   => false,
        'upgrade'             => false,
    );

    if (isSuperUser()) {
        return true;
    }
    if (accessLevel($action) == 'none' || empty($actionPages[$action])) {
        return false;
    }

    return (bool) checkAccess($actionPages[$action]);
}

/**
 * The ids of the lists the current admin may use.
 *
 * @return array|null list ids, indexed by id, or null when the admin can use every list
 */
function ownedListIds()
{
    $access = accessLevel('list');
    if ($access == 'all') {
        return null;
    }
    $ids = array();
    if ($access == 'owner') {
        $req = Sql_Query(sprintf('select id from %s where owner = %d',
            $GLOBALS['tables']['list'], $_SESSION['logindetails']['id']));
        while ($row = Sql_Fetch_Row($req)) {
            $ids[$row[0]] = $row[0];
        }
    }

    return $ids;
}

/**
 * Whether the current admin may use a list: super users, or the owner of the list.
 */
function canAccessList($listid)
{
    $owned = ownedListIds();

    return $owned === null || isset($owned[(int) $listid]);
}

/**
 * Whether the current admin may use a campaign: super users, or the owner of the campaign.
 */
function canAccessCampaign($messageid)
{
    $access = accessLevel('message');
    if ($access != 'owner') {
        return $access == 'all';
    }
    $found = Sql_Fetch_Row_Query(sprintf('select id from %s where id = %d and owner = %d',
        $GLOBALS['tables']['message'], $messageid, $_SESSION['logindetails']['id']));

    return !empty($found[0]);
}

/**
 * SQL condition that limits a query on campaign data to the campaigns the current admin may use.
 *
 * @param string $column the column that holds the campaign id
 *
 * @return string condition starting with "and", or an empty string when the admin can use every campaign
 */
function ownedCampaignsAnd($column)
{
    $access = accessLevel('message');
    if ($access == 'all') {
        return '';
    }
    if ($access != 'owner') {
        return ' and 1 = 0 ';
    }

    return sprintf(' and %s in (select id from %s where owner = %d) ',
        $column, $GLOBALS['tables']['message'], $_SESSION['logindetails']['id']);
}

/**
 * SQL condition for bounces, like ownedCampaignsAnd. Bounces of system messages (campaign id -1)
 * do not belong to a campaign, so they are always included.
 */
function ownedBouncesAnd($column)
{
    $owned = ownedCampaignsAnd($column);

    return $owned === '' ? '' : sprintf(' and (%s = -1 or (1 = 1 %s)) ', $column, $owned);
}

/**
 * Whether the current admin may view and change a subscriber: super users, or the owner of a list
 * the subscriber is on. A subscriber that was just added is not on any list yet, so it stays
 * available to the admin who added it, for the rest of the session or until it is put on a list.
 */
function canAccessSubscriber($userid)
{
    $access = accessLevel('user');
    if ($access != 'owner') {
        return $access == 'all';
    }
    $lists = Sql_Fetch_Row_Query(sprintf(
        'select count(*), sum(list.owner = %d) from %s listuser join %s list on listuser.listid = list.id where listuser.userid = %d',
        $_SESSION['logindetails']['id'], $GLOBALS['tables']['listuser'], $GLOBALS['tables']['list'], $userid));
    if (empty($lists[0])) {
        return !empty($_SESSION['addedsubscribers'][(int) $userid]);
    }

    return !empty($lists[1]);
}
