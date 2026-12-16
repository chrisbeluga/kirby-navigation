<?php
use Kirby\Data\Yaml;
return [
  // This method is the preferred way to get all the link items
  // (with all child links) as a nested array.
  // Do not use $field->toArray() in case of the navigation field.
  'toNavigationArray' => function ($field) {
    // Refresh items to get the current multilang URL and page titles
    require __DIR__ . '/../includes/refresh_item.inc.php';
    $items=$refresh_items($field->yaml(), $field->key(), $field->model());
    $lang_code=kirby()->languages()->isNotEmpty() ? kirby()->language()->code() : 'default';

    // Links to draft pages (the page itself or one of its parents is a draft).
    // Option 'chrisbeluga.navigation.drafts':
    // - 'show' (default): output them like any other link
    // - 'auth': output them only for logged-in users (visitors get a 404 there anyway)
    // - 'hide': never output them
    // A hidden item takes its child items with it.
    $drafts=option('chrisbeluga.navigation.drafts', 'show');
    $show_drafts=$drafts==='show' || ($drafts==='auth' && kirby()->user() !== null);
    $is_draft = function($item) {
      $page=null;
      if (!empty($item['uuid_uri'])) {
        $page=kirby()->page($item['uuid_uri']);
      }
      if (!$page && !empty($item['id'])) {
        $page=kirby()->page($item['id']);
      }
      if (!$page) {
        return FALSE;
      }
      foreach ($page->parents()->add($page) as $p) {
        if ($p->isDraft()) {
          return TRUE;
        }
      }
      return FALSE;
    };

    // Leave out draft links, unless they are to be shown (see above).
    // Keys are kept, the 'navigation' snippet and toNavigationStructure() do not rely on them.
    $filter_drafts = function($items) use ($show_drafts, $is_draft) {
      if ($show_drafts) {
        return $items;
      }
      return array_filter($items, fn ($item) => !(is_array($item) && ($item['type'] ?? '')=='page' && $is_draft($item)));
    };

    // Use anonymous recursive function to process child items
    $process_item = function($item, $depth=1) use (&$process_item, &$filter_drafts, $lang_code, $is_draft) {
      $item['depth']=$depth;
      $item['isDraft']=$item['type']=='page' && $is_draft($item);
      // To help markup generation, set 'url', 'text', 'title'
      // and the optional 'anchor' according to the current language
      if ($item['type']=='page') {
        $item['url']=$item[$lang_code . '_page_url'];
        $item['text']=$item[$lang_code . '_link_text'];
        $item['title']=$item[$lang_code . '_link_title'];
        if (isset($item[$lang_code . '_link_anchor'])) {
          $item['anchor']='#' . $item[$lang_code . '_link_anchor'];
        }
        else {
          $item['anchor']='';
        }
        if ($item['text']=='') {
          $item['text']=$item[$lang_code . '_page_title'];
        }
        if ($item['title']=='') {
          $item['title']=$item[$lang_code . '_page_title'];
        }
      }
      elseif ($item['type']=='custom') {
        $item['text']=$item[$lang_code . '_link_text'];
        $item['title']=$item[$lang_code . '_link_title'];
      }
      else {
        $item['error']=TRUE;
        return $item;
      }
      if ($item['title']==$item['text']) {
        // No need to have a title
        $item['title']='';
      }
      // Values used by previous plugin version
      $item['isOpen']=kirby()->url('current') === $item['url'];
      // To help markup generation and customization, put all attributes into an array
      $item['attributes']=[];
      if ($item['title']!='') {
        $item['attributes']['title']=$item['title'];
      }
      if (isset($item['class']) && ($item['class']!=='')) {
        $item['attributes']['class']=$item['class'];
      }
      if (isset($item['target']) && ($item['target']!='')) {
        $item['attributes']['target']=$item['target'];
      }
      if ($item['url'] === kirby()->url('current')) {
        $item['attributes']['aria-current']='page';
      }
      // process child items as well, if any
      $item['isChildOpen']=FALSE;
      if (!empty($item['children'])) {
        $item['children']=$filter_drafts($item['children']);
        foreach (array_keys($item['children']) as $key) {
          $item['children'][$key]=$process_item($item['children'][$key], $depth+1);
          // keep track whether any child item is active
          if (!empty($item['children'][$key]['isOpen']) || !empty($item['children'][$key]['isChildOpen'])) {
            $item['isChildOpen']=TRUE;
          }
        }
      }
      return $item;
    };
    if (is_array($items) && $items) {
      $items=$filter_drafts($items);
      foreach (array_keys($items) as $key) {
        $items[$key]=$process_item($items[$key]);
      }
    }
    return $items;
  },
  // This method is the preferred way to output the markup of a
  // navigation field from your template files.
  'toNavigationMarkup' => function ($field) {
    // Refresh items to get the current multilang URL and page titles
    // and set item values needed for markup generation
    $items=$field->toNavigationArray();
    // Generate HTML
    return snippet('navigation', [
      'children' => $items
    ]);
  },
  // This method is provided only for compatibility reasons,
  // to help the users of older plugin versions
  'toNavigationStructure' => function ($field) {
    // Use anonymous recursive function to process child items
    $process_item = function($key, $item) use (&$process_item) {
      // Preserve any original 'id' value as 'link_id'
      $item['link_id']=$item['id'] ?? '';
      // Overwrite the 'id' (slug) value in link items,
      // because the Structure class also uses it as index
      $item['id']=$key;
      // process child items as well, if any
      if (!empty($item['children'])) {
        foreach (array_keys($item['children']) as $child_key) {
          $item['children'][$child_key]=$process_item($child_key, $item['children'][$child_key]);
        }
      }
      return $item;
    };
    // Refresh items to get the current multilang URL and page titles
    // and set item values needed for markup generation
    $items=$field->toNavigationArray();
    if (is_array($items) && $items) {
      foreach ($items as $key => $item) {
        $items[$key]=$process_item($key, $item);
      }
    }
    $modified_field=$field->value(Yaml::encode($items));
    return $modified_field->toStructure();
  },
];
