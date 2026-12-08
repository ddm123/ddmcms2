<?php

namespace News\Block;

use Core\Block\Frontend\Template;
use Core\Block\AbstractBlock;
use Ddm;
use Ddm\StringHelper;
use News\Model\Category;
use News\Model\News;

/**
 * 这不是一个自由软件！您只能在不用于商业目的的前提下对程序代码进行修改和使用；
 * 不允许对程序代码以任何形式任何目的的再发布。
 *
 * @author ddm
 * @copyright (c) 2010-2014 DDMCMS http://jinshui8.com/
 */
class View extends AbstractBlock
{

    protected int $_categoryId = 0;

    protected Category|null|false $_category = false;

    public function init(): static
    {
        $this->setTemplate('view.phtml');
        $news = $this->getNews();
        $template = $this->getTemplateObject();

        if (!($template instanceof Template)) {
            throw new \RuntimeException('Template object is not instance of Core\Block\Frontend\Template');
        }

        $template->setTitle(Ddm::getTranslate('news')->translate('新闻中心'));
        $keywords = Ddm::getTranslate('news')->translate('新闻中心');
        $template->getBreadcrumb()->addCrumb(['label' => Ddm::getTranslate('news')->translate('新闻中心'), 'link' => Ddm::getUrl('news')]);
        $this->addBlock($this->createBlock('news', 'news.hot'), 'hot')->addBlock($this->createBlock('news', 'news.category'), 'category')->addBlock($this->createBlock('news', 'news.detail'), 'detail');
        if ($this->getCategory()) {
            $template->addTitle($this->_category->name);
            $template->getBreadcrumb()->addCrumb(['label' => $this->_category->name, 'link' => $this->_category->getCategoryUrl()]);
            $keywords .= ',' . $this->_category->name;
        }
        $keywords .= ',' . ($news->meta_keywords ? $news->meta_keywords : $news->title);
        $template->addTitle(StringHelper::singleton()->escapeHtml($news->title))->addMeta('description', StringHelper::singleton()->escapeHtml($news->meta_description ? $news->meta_description : StringHelper::singleton()->cutString($news->content, 200, '...', true)))->addMeta('keywords', StringHelper::singleton()->escapeHtml($keywords));
        return parent::init();
    }

    /**
     * @return News
     */
    public function getNews(): News
    {
        return Ddm::registry('current_news');
    }

    /**
     * @return Category|null|false
     */
    public function getCategory(): Category|null|false
    {
        if ($this->_category === false) {
            $this->_category = Ddm::registry('current_category');
            if (!$this->_category && $this->getNews() && $this->getNews()->category_id) {
                $this->_category = new Category();
                $this->_category->load($this->getNews()->category_id);
                if ($this->_categoryId = (int) $this->_category->getId()) {
                    Ddm::register('current_category', $this->_category);
                } else {
                    $this->_category = null;
                }
            } elseif ($this->_category) {
                $this->_categoryId = (int) $this->_category->getId();
            } else {
                $this->_categoryId = 0;
            }
        }
        return $this->_category;
    }

    /**
     * @return int
     */
    public function getCategoryId(): int
    {
        return $this->_categoryId;
    }
}
