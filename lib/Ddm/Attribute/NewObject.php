<?php
namespace Ddm\Attribute;

/**
 * 这不是一个自由软件！您只能在不用于商业目的的前提下对程序代码进行修改和使用；
 * 不允许对程序代码以任何形式任何目的的再发布。
 *
 * @author ddm
 * @copyright (c) 2010-2014 DDMCMS http://jinshui8.com/
 */

use Attribute;

#[Attribute(Attribute::TARGET_PARAMETER)]
class NewObject
{
    public function __construct(
        private bool $useLazy = true
    ) {}

    public function isUseLazy(): bool
    {
        return $this->useLazy;
    }
}
