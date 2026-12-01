import { defineStore } from "pinia";

export const useAdminStore = defineStore('adminStore', {
    id: "adminStore",
    state: () => ({
        activeTab: 'users',
        previousTab: 'address',
        selectedAddressId: null,
        isLoading: false,
    }),
    getters: {
        getActiveTab() {
            return this.activeTab;
        },
        getIsLoading() {
            return this.isLoading;
        }
    },
    actions: {
        setActiveTab(tab) {
            this.activeTab = tab;
        },
        openAddressDetail(houseId) {
            if (this.activeTab !== 'addressDetail') {
                this.previousTab = this.activeTab;
            }
            this.selectedAddressId = houseId;
            this.activeTab = 'addressDetail';
        },
        setIsLoading(isLoading) {
            this.isLoading = isLoading;
        }
    },
});
