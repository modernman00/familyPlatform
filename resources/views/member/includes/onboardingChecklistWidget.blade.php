<div class="card border-0 shadow-sm mb-4 overflow-hidden onboarding-wizard-card"
     id="onboardingChecklistWidget"
     style="border-radius: 20px; background: linear-gradient(135deg, #2a0a0d 0%, #2a0a0d 40%, #8a1019 100%); color: #ffffff; border: 1.5px solid rgba(239,107,115, 0.4);"
     x-data="onboardingChecklist()"
     x-init="initState()"
     x-show="visible && !isDone()"
     x-cloak
     x-transition:enter="transition ease-out duration-300"
     x-transition:enter-start="opacity-0 transform -translate-y-4"
     x-transition:enter-end="opacity-100 transform translate-y-0"
     x-transition:leave="transition ease-in duration-300"
     x-transition:leave-start="opacity-100 transform translate-y-0"
     x-transition:leave-end="opacity-0 transform -translate-y-4">

    <!-- Card Header -->
    <div class="card-header bg-transparent border-0 pt-4 px-4 pb-2 d-flex justify-content-between align-items-start">
        <div class="d-flex align-items-center gap-3">
            <div class="rounded-circle p-2 d-flex align-items-center justify-content-center"
                 style="width: 44px; height: 44px; background: rgba(245, 158, 11, 0.2); color: #fbbf24; border: 1px solid rgba(245, 158, 11, 0.45);">
                <i class="bi bi-lightning-charge-fill fs-5"></i>
            </div>
            <div>
                <div class="d-flex align-items-center gap-2">
                    <h5 class="mb-0 fw-bold text-white" style="font-size: 1.1rem; letter-spacing: -0.01em;">
                        60-Second Quick-Start
                    </h5>
                    <span class="badge rounded-pill bg-warning text-dark fw-bold px-2 py-0.5" style="font-size: 0.72rem;">
                        <span x-text="state.completed_count"></span>/3 Done
                    </span>
                </div>
                <p class="mb-0 text-white-50" style="font-size: 0.9rem;">
                    Unlock the full power of your family dynasty in 3 fast steps
                </p>
            </div>
        </div>

        <div class="d-flex align-items-center gap-2">
            <button type="button" 
                    class="btn-close btn-close-white" 
                    @click="dismiss()" 
                    aria-label="Dismiss checklist"
                    title="Dismiss"></button>
        </div>
    </div>

    <!-- Progress Bar -->
    <div class="px-4 pt-2 pb-1">
        <div class="progress" style="height: 6px; background-color: rgba(255, 255, 255, 0.15); border-radius: 999px;">
            <div class="progress-bar bg-warning progress-bar-striped progress-bar-animated" 
                 role="progressbar" 
                 :style="`width: ${state.progress_percentage}%`" 
                 :aria-valuenow="state.progress_percentage" 
                 aria-valuemin="0" 
                 aria-valuemax="100"></div>
        </div>
    </div>

    <!-- Card Body: 3 Interactive Action Steps -->
    <div class="card-body px-4 pt-3 pb-4">
        <div class="d-flex flex-column gap-2.5">
            
            <!-- Step 1: Build Living Family Tree -->
            <div class="p-3 rounded-3 d-flex align-items-center justify-content-between flex-wrap gap-2 transition-all"
                 :style="state.steps?.explore_tree?.done ? 'background: rgba(16, 185, 129, 0.15); border: 1px solid rgba(52, 211, 153, 0.35);' : 'background: rgba(15, 23, 42, 0.45); border: 1px solid rgba(255, 255, 255, 0.12);'">
                <div class="d-flex align-items-center gap-3 min-w-0">
                    <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0"
                         :style="state.steps?.explore_tree?.done ? 'width: 32px; height: 32px; background: #10b981; color: #ffffff;' : 'width: 32px; height: 32px; background: rgba(255, 255, 255, 0.15); color: #ffffff;'">
                        <i class="bi" :class="state.steps?.explore_tree?.done ? 'bi-check-lg' : 'bi-diagram-3-fill'"></i>
                    </div>
                    <div>
                        <div class="fw-bold text-white" style="font-size: 0.9rem;" :class="{'text-decoration-line-through text-white-50': state.steps?.explore_tree?.done}">
                            1. Build Your Living Family Tree
                        </div>
                        <div class="text-white-50" style="font-size: 0.875rem;">
                            Add parents and siblings to preserve family heritage, connect generations, and auto-track kinship.
                        </div>
                    </div>
                </div>
                <template x-if="!state.steps?.explore_tree?.done">
                    <a href="/organogram?mode=canvas" 
                       class="btn btn-sm btn-warning rounded-pill px-3 fw-bold text-dark shadow-sm d-inline-flex align-items-center gap-1"
                       style="font-size: 0.78rem; min-height: 44px; white-space: nowrap; flex-shrink: 0;"
                       @click="markStep('explore_tree')">
                        Build Tree <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                </template>
                <template x-if="state.steps?.explore_tree?.done">
                    <span class="badge bg-success text-white rounded-pill px-2.5 py-1" style="font-size: 0.72rem;">Completed ✓</span>
                </template>
            </div>

            <!-- Step 2: 1-Tap Family Invite (WhatsApp / WebShare) -->
            <div class="p-3 rounded-3 d-flex align-items-center justify-content-between flex-wrap gap-2 transition-all"
                 :style="state.steps?.invite_family?.done ? 'background: rgba(16, 185, 129, 0.15); border: 1px solid rgba(52, 211, 153, 0.35);' : 'background: rgba(15, 23, 42, 0.45); border: 1px solid rgba(255, 255, 255, 0.12);'">
                <div class="d-flex align-items-center gap-3 min-w-0">
                    <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0"
                         :style="state.steps?.invite_family?.done ? 'width: 32px; height: 32px; background: #10b981; color: #ffffff;' : 'width: 32px; height: 32px; background: rgba(255, 255, 255, 0.15); color: #ffffff;'">
                        <i class="bi" :class="state.steps?.invite_family?.done ? 'bi-check-lg' : 'bi-person-plus-fill'"></i>
                    </div>
                    <div>
                        <div class="fw-bold text-white" style="font-size: 0.9rem;" :class="{'text-decoration-line-through text-white-50': state.steps?.invite_family?.done}">
                            2. Invite Relatives to Connect
                        </div>
                        <div class="text-white-50" style="font-size: 0.875rem;">
                            Share your code: <strong class="text-warning" x-text="state.invite_data?.family_code"></strong> with parents, siblings, or kin.
                        </div>
                    </div>
                </div>
                <template x-if="!state.steps?.invite_family?.done">
                    <div class="d-flex gap-2">
                        <button type="button" 
                                class="btn btn-sm btn-warning rounded-pill px-3 fw-bold text-dark shadow-sm d-inline-flex align-items-center gap-1"
                                style="font-size: 0.78rem; min-height: 44px; white-space: nowrap; flex-shrink: 0;"
                                data-bs-toggle="modal" 
                                data-bs-target="#inviteFamilyModal"
                                @click="openInviteModal()">
                            <i class="bi bi-person-lines-fill"></i> Invite Family
                        </button>
                    </div>
                </template>
                <template x-if="state.steps?.invite_family?.done">
                    <span class="badge bg-success text-white rounded-pill px-2.5 py-1" style="font-size: 0.72rem;">Connected ✓</span>
                </template>
            </div>

            <!-- Step 3: Post First Family Memory -->
            <div class="p-3 rounded-3 d-flex align-items-center justify-content-between flex-wrap gap-2 transition-all"
                 :style="state.steps?.post_memory?.done ? 'background: rgba(16, 185, 129, 0.15); border: 1px solid rgba(52, 211, 153, 0.35);' : 'background: rgba(15, 23, 42, 0.45); border: 1px solid rgba(255, 255, 255, 0.12);'">
                <div class="d-flex align-items-center gap-3 min-w-0">
                    <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0"
                         :style="state.steps?.post_memory?.done ? 'width: 32px; height: 32px; background: #10b981; color: #ffffff;' : 'width: 32px; height: 32px; background: rgba(255, 255, 255, 0.15); color: #ffffff;'">
                        <i class="bi" :class="state.steps?.post_memory?.done ? 'bi-check-lg' : 'bi-camera-fill'"></i>
                    </div>
                    <div>
                        <div class="fw-bold text-white" style="font-size: 0.9rem;" :class="{'text-decoration-line-through text-white-50': state.steps?.post_memory?.done}">
                            3. Share Your First Family Photo/Update
                        </div>
                        <div class="text-white-50" style="font-size: 0.875rem;">
                            Post a picture, story, or milestone to the private family feed.
                        </div>
                    </div>
                </div>
                <template x-if="!state.steps?.post_memory?.done">
                    <button type="button" 
                            class="btn btn-sm btn-light rounded-pill px-3 fw-bold text-primary shadow-sm"
                            style="font-size: 0.78rem; min-height: 32px;"
                            data-bs-toggle="modal" 
                            data-bs-target="#postModal"
                            @click="markStep('post_memory')">
                        Create Post <i class="bi bi-plus-circle ms-1"></i>
                    </button>
                </template>
                <template x-if="state.steps?.post_memory?.done">
                    <span class="badge bg-success text-white rounded-pill px-2.5 py-1" style="font-size: 0.72rem;">Posted ✓</span>
                </template>
            </div>
        </div>
    </div>
</div>

