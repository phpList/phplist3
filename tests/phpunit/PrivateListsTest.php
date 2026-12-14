<?php

require __DIR__ . '/../../public_html/lists/admin/inc/privatelists.php';

class PrivateListsTest extends PHPUnit\Framework\TestCase
{
    /**
     * @test
     * @dataProvider saveProvider
     */
    public function canSaveListSubscription($isPrivate, $showPrivate, $listid, $existing, $expected)
    {
        $this->assertSame($expected, canSaveListSubscription($isPrivate, $showPrivate, $listid, $existing));
    }

    public function saveProvider()
    {
        return [
            'public list, constant off'                    => [false, false, 1, [], true],
            'public list, constant on'                     => [false, true, 1, [], true],
            'private, not subscribed, constant off'        => [true, false, 5, [], false],
            'private, not subscribed, constant on'         => [true, true, 5, [], false],
            'private, not subscribed, other private on'    => [true, true, 5, [6], false],
            'private, already subscribed, constant on'     => [true, true, 5, [5], true],
            'private, already subscribed, constant off'    => [true, false, 5, [5], false],
            'private, id given as string'                  => [true, true, '5', [5], true],
        ];
    }

    /**
     * @test
     * @dataProvider showProvider
     */
    public function canShowList($isPrivate, $listid, $subscribed, $expected)
    {
        $this->assertSame($expected, canShowList($isPrivate, $listid, $subscribed));
    }

    public function showProvider()
    {
        return [
            'public list'                       => [false, '1', [], true],
            'private, not subscribed'           => [true, '5', [], false],
            'private, subscribed'               => [true, '5', ['5'], true],
            'private, other private subscribed' => [true, '5', ['6'], false],
        ];
    }
}
