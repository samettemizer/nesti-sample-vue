import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router';
import { useAuthStore } from '@/stores/authStore';
import type { Policy } from '@/shared/permission';

declare module 'vue-router' {
  interface RouteMeta {
    /** Title displayed in the menu. */
    title?: string;
    /** Policy required to view the page; otherwise, signing in is sufficient. */
    policy?: Policy;
    /** Page that does not require signing in (sign-in screen). */
    public?: boolean;
  }
}

const paths: RouteRecordRaw[] = [
  {
    path: '/sign-in',
    name: 'sign-in',
    component: () => import('@/pages/SignIn.vue'),
    meta: { title: 'Sign In', public: true }
  },
  {
    path: '/',
    component: () => import('@/layout/PanelLayout.vue'),
    children: [
      {
        path: '',
        name: 'dashboard',
        component: () => import('@/pages/Dashboard.vue'),
        meta: { title: 'Dashboard', policy: 'Read' }
      },
      {
        path: 'members',
        name: 'members',
        component: () => import('@/pages/members/MemberList.vue'),
        meta: { title: 'Members', policy: 'Read' }
      },
      {
        path: 'members/:memberId',
        name: 'member-detail',
        component: () => import('@/pages/members/MemberDetail.vue'),
        meta: { title: 'Member Details', policy: 'Read' }
      },
      {
        path: 'transactions',
        name: 'transactions',
        component: () => import('@/pages/transactions/TransactionList.vue'),
        meta: { title: 'Transactions', policy: 'Read' }
      },
      {
        path: 'announcements',
        name: 'announcements',
        component: () => import('@/pages/announcements/AnnouncementList.vue'),
        meta: { title: 'Announcements', policy: 'Read' }
      },
      {
        path: 'apartments',
        name: 'apartments',
        component: () => import('@/pages/apartments/ApartmentList.vue'),
        meta: { title: 'Apartments', policy: 'Read' }
      },
      {
        path: 'apartments/expense-settings',
        name: 'expense-settings',
        component: () => import('@/pages/apartments/ExpenseSettings.vue'),
        meta: { title: 'Expense Settings', policy: 'ApartmentManagement' }
      },
      {
        path: 'panel-users',
        name: 'panel-users',
        component: () => import('@/pages/users/UserList.vue'),
        meta: { title: 'Panel Users', policy: 'UserManagement' }
      },
      {
        path: 'account/password',
        name: 'change-password',
        component: () => import('@/pages/account/ChangePassword.vue'),
        meta: { title: 'Change Password' }
      }
    ]
  },
  {
    path: '/:unmapped(.*)*',
    redirect: { name: 'dashboard' }
  }
];

export const router = createRouter({
  history: createWebHistory(),
  routes: paths,
  scrollBehavior: () => ({ top: 0 })
});

router.beforeEach((target) => {
  const auth = useAuthStore();

  if (target.meta.public) {
    return auth.isSignedIn ? { name: 'dashboard' } : true;
  }

  if (!auth.isSignedIn) {
    return { name: 'sign-in', query: { returnTo: target.fullPath } };
  }

  if (target.meta.policy && !auth.isAuthorized(target.meta.policy)) {
    return { name: 'dashboard' };
  }

  return true;
});

router.afterEach((target) => {
  document.title = target.meta.title ? `${target.meta.title} · UncleFuat` : 'UncleFuat Management Panel';
});
