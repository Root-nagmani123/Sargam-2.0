<?php

// Dashboard module cards (SidebarMenuTree::moduleCards), built from the sidebar menus.
// 'group': one card per sidebar group of the dashboard's header tab (the icon rail).
// 'menu':  one card per top-level menu of those groups instead.
return [
    'level' => env('DASHBOARD_MENU_CARD_LEVEL', 'group'),
];
