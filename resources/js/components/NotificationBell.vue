<template>
    <div ref="bell" class="ml-3" :class="isAdmin ? 'md:relative' : 'relative'">
        <button @click="toggleDropdown"
            class="relative p-1 rounded-full text-gray-400 hover:text-gray-500 focus:outline-none">
            <span class="sr-only">View notifications</span>
            <svg class="h-6 w-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round"
                    d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75v-.7V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1 -2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1 -5.714 0m5.714 0a3 3 0 1 1 -5.714 0" />
            </svg>
            <span v-if="unreadCount > 0"
                class="absolute top-0 right-0 block h-2 w-2 rounded-full bg-red-500 ring-2 ring-white"></span>
        </button>

        <div v-show="isOpen"
            class="absolute z-10 mt-2 origin-top-right rounded-md bg-white py-1 shadow-lg ring-1 ring-black ring-opacity-5 focus:outline-none"
            :class="isAdmin ? 'right-4 top-full w-[min(32rem,calc(100vw-2rem))] md:right-0' : 'right-0 w-80'"
            style="max-height: 400px; overflow-y: auto;" @scroll="handleScroll">
            <div class="px-4 py-2 border-b border-gray-200 flex justify-between items-center">
                <p class="text-sm font-medium text-gray-700">Notifications</p>
                <button @click="markAllAsRead" class="text-xs text-indigo-600 hover:text-indigo-500"
                    :disabled="unreadCount === 0 || markingAllAsRead">
                    Mark all as read
                </button>
            </div>

            <div v-if="loading && notifications.length === 0" class="p-4 text-center text-sm text-gray-500">
                Loading...</div>
            <div v-if="!loading && notifications.length === 0" class="p-4 text-center text-sm text-gray-500">
                You have no new notifications.</div>

            <a v-for="notification in notifications" :key="notification.id" :href="notification.data.link"
                @click.prevent="markAsRead(notification)"
                class="block px-4 py-3 text-sm text-gray-700 hover:bg-gray-100"
                :class="{ 'bg-gray-50 font-semibold': !notification.read_at }">
                <p :class="isAdmin ? '[overflow-wrap:anywhere]' : 'truncate'">{{ notification.data.message }}</p>
                <p class="text-xs text-gray-500">{{ new Date(notification.created_at).toLocaleString() }}</p>
            </a>

            <div v-if="loadingMore" class="p-4 text-center text-sm text-gray-500">Loading more...</div>
        </div>
    </div>
</template>

<script>
import { ref, watch, onMounted, onUnmounted } from 'vue';
import axios from 'axios';

const AUTO_READ_DELAY_MS = 2500;

export default {
    props: {
        userId: {
            type: Number,
            required: true,
        },
        isAdmin: Boolean,
    },
    setup(props) {
        const bell = ref(null);
        const isOpen = ref(false);
        const notifications = ref([]);
        const unreadCount = ref(0);
        const markingAllAsRead = ref(false);
        const loading = ref(true);
        const loadingMore = ref(false);
        const page = ref(1);
        const lastPage = ref(1);

        const fetchNotifications = async () => {
            if (page.value > lastPage.value && page.value > 1) return;
            if (page.value === 1) loading.value = true;
            else loadingMore.value = true;

            try {
                const response = await axios.get(`/api/notifications?page=${page.value}`, {
                    withCredentials: true
                });
                const data = response.data;
                notifications.value = page.value === 1 ? data.notifications.data : [...notifications.value, ...data.notifications.data];
                unreadCount.value = data.unread_count;
                lastPage.value = data.notifications.last_page;
            } catch (error) {
                console.error('Error fetching notifications:', error);
            } finally {
                loading.value = false;
                loadingMore.value = false;
            }
        };

        const handleScroll = (event) => {
            const { scrollTop, clientHeight, scrollHeight } = event.target;
            if (scrollTop + clientHeight >= scrollHeight - 50 && page.value < lastPage.value && !loadingMore.value) {
                page.value++;
                fetchNotifications();
            }
        };

        const toggleDropdown = () => {
            isOpen.value = !isOpen.value;
            if (isOpen.value && notifications.value.length === 0) {
                fetchNotifications();
            }
        };

        const closeOnOutsideClick = (event) => {
            if (isOpen.value && !bell.value?.contains(event.target)) {
                isOpen.value = false;
            }
        };

        const markAsRead = async (notification) => {
            if (!notification.read_at) {
                try {
                    await axios.put(`/api/notifications/${notification.id}/read`, {}, {
                        withCredentials: true
                    });
                    notification.read_at = new Date().toISOString();
                    unreadCount.value = Math.max(0, unreadCount.value - 1);
                } catch (error) {
                    console.error('Error marking as read:', error);
                }
            }
            window.location.href = notification.data.link;
        };

        const markAllAsRead = async () => {
            if (unreadCount.value === 0 || markingAllAsRead.value) return;

            markingAllAsRead.value = true;
            try {
                await axios.put('/api/notifications/read-all', {}, {
                    withCredentials: true
                });
                const readAt = new Date().toISOString();
                notifications.value.forEach(notification => {
                    notification.read_at ??= readAt;
                });
                unreadCount.value = 0;
            } catch (error) {
                console.error('Error marking all as read:', error);
            } finally {
                markingAllAsRead.value = false;
            }
        };

        watch(
            () => isOpen.value && unreadCount.value > 0,
            (shouldAutoRead, _, onCleanup) => {
                if (!shouldAutoRead) return;

                const timer = setTimeout(markAllAsRead, AUTO_READ_DELAY_MS);
                onCleanup(() => clearTimeout(timer));
            },
        );

        onMounted(() => {
            document.addEventListener('click', closeOnOutsideClick, true);
            fetchNotifications();

            if (window.Echo) {
                window.Echo.private(`App.Models.User.${props.userId}`)
                    .notification(() => {
                        page.value = 1;
                        fetchNotifications();
                    });
            }
            
            // Listen for product submission event to refresh notifications
            document.addEventListener('product-submitted', handleProductSubmitted);
        });

        const handleProductSubmitted = () => {
            // Refresh notifications after a short delay to allow the server to process the notification
            setTimeout(() => {
                page.value = 1; // Reset to first page
                fetchNotifications(); // Fetch latest notifications
            }, 1000); // 1 second delay to ensure notification is processed
        };

        onUnmounted(() => {
            document.removeEventListener('click', closeOnOutsideClick, true);
            document.removeEventListener('product-submitted', handleProductSubmitted);
        });

        return {
            bell,
            isOpen,
            notifications,
            unreadCount,
            markingAllAsRead,
            loading,
            loadingMore,
            toggleDropdown,
            markAsRead,
            markAllAsRead,
            handleScroll,
        };
    },
};
</script>
