// Screens built in the web app. A module that gets its own Pro screen adds a route here
// and one line in WA_PRO_PAGES (lib/web_api.php). Everything else opens as its classic page.
export default [
  { path: '/', redirect: '/home' },
  { path: '/home', name: 'Home', icon: 'home', component: './Home' },
  { path: '/people/employees', name: 'Employee master', component: './people/Employees' },
  { path: '/people/employees/new', component: './people/Employee', hideInMenu: true },
  { path: '/people/employees/:id', component: './people/Employee', hideInMenu: true },
  { path: '/*', layout: false, component: './exception/404' },
];
