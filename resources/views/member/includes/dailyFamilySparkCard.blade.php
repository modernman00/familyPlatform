
<section class="card shadow-sm mb-4 fp-spark-card"
         id="dailyFamilySparkCard"
         data-id="dailyFamilySparkCard"
         aria-label="Daily Family Spark"
         x-data="dailyFamilySparkWidget()"
         x-init="initSpark()"
         x-cloak>

  <!-- Crimson Branded Header (Strict WCAG AA White/Gold on Crimson) -->
  <div class="fp-spark-header px-3 px-sm-4 py-3 d-flex align-items-center justify-content-between gap-2 flex-wrap">
    <div class="d-flex align-items-center gap-2 min-w-0">
      <span class="badge rounded-pill px-3 py-1 fw-bold fp-spark-badge"
            x-text="spark ? spark.badge_label : 'DAILY SPARK'"></span>
      <span class="fp-spark-byline"
            x-text="spark ? ('By ' + spark.created_by_name) : 'Loading today\'s spark...'"></span>
    </div>

    <div class="d-flex align-items-center gap-2">
      <button type="button"
              class="btn btn-sm btn-warning text-dark fw-bold rounded-pill px-3 fp-spark-btn-action d-inline-flex align-items-center gap-2"
              @click.stop="openCreateModal()">
        <i class="bi bi-stars" aria-hidden="true"></i>
        <span>Spark a Question</span>
      </button>
    </div>
  </div>

  <!-- Card Body -->
  <div class="card-body p-3 p-sm-4">

    <!-- State 6: Loading Skeleton -->
    <template x-if="loading && !loaded">
      <div class="d-flex flex-column gap-3 py-2" aria-busy="true">
        <div class="fp-spark-skeleton" style="width: 55%; height: 22px;"></div>
        <div class="fp-spark-skeleton" style="width: 90%;"></div>
        <div class="fp-spark-skeleton" style="width: 75%;"></div>
        <div class="d-flex gap-2 mt-1">
          <div class="fp-spark-skeleton" style="width: 120px; height: 44px; border-radius: 999px;"></div>
          <div class="fp-spark-skeleton" style="width: 140px; height: 44px; border-radius: 999px;"></div>
        </div>
      </div>
    </template>

    <!-- State 5: Error / Offline Banner with Retry -->
    <template x-if="errorMessage">
      <div class="alert alert-danger d-flex align-items-center justify-content-between gap-2 rounded-3 mb-3" role="alert">
        <span class="fw-semibold" style="font-size: var(--text-sm, 0.875rem);" x-text="errorMessage"></span>
        <button type="button"
                class="btn btn-sm btn-outline-danger fp-spark-btn-action px-3"
                @click="loadSpark()">
          Retry
        </button>
      </div>
    </template>

    <!-- Loaded Spark Content -->
    <template x-if="loaded && spark">
      <div class="d-flex flex-column gap-3">
        <!-- Title & Prompt (Zero mid-word truncation) -->
        <div>
          <h3 class="fw-bold mb-1 fp-spark-title"
              x-text="spark.title"></h3>
          <p class="mb-0 fp-spark-prompt"
             x-text="spark.prompt_text"></p>
        </div>

        <!-- Optional Archive Flashback Photo -->
        <template x-if="spark.media_url">
          <div class="rounded-3 overflow-hidden border" style="max-height: 280px; background: #0f172a;">
            <img :src="sparkMediaUrl(spark.media_url)"
                 alt="Family archive memory"
                 width="640"
                 height="280"
                 class="w-100 object-fit-cover"
                 style="max-height: 280px;"
                 loading="lazy"
                 decoding="async">
          </div>
        </template>

        <!-- 1-Tap Poll / Game Options -->
        <template x-if="spark.options && spark.options.length > 0">
          <div class="d-flex flex-column gap-2" role="group" aria-label="Spark poll options">
            <template x-for="opt in spark.options" :key="opt.index">
              <button type="button"
                      class="w-100 px-3 py-2 fp-spark-option-btn position-relative overflow-hidden d-flex align-items-center justify-content-between gap-2"
                      :class="{ 'is-selected': spark.user_vote_index === opt.index }"
                      :disabled="votingOption !== null"
                      @click="castVote(opt.index)">
                <div class="position-relative z-1 d-flex align-items-center gap-2 min-w-0 flex-grow-1">
                  <span class="spinner-border spinner-border-sm text-danger"
                        role="status"
                        aria-hidden="true"
                        x-show="votingOption === opt.index"></span>
                  <i class="bi"
                     :class="spark.user_vote_index === opt.index ? 'bi-check-circle-fill text-danger' : 'bi-circle text-secondary'"
                     x-show="votingOption !== opt.index"
                     aria-hidden="true"></i>
                  <span class="fw-semibold" style="overflow-wrap: anywhere; text-align: left;" x-text="opt.label"></span>
                </div>
                <span class="position-relative z-1 fp-spark-option-pct flex-shrink-0"
                      x-show="spark.total_votes > 0"
                      x-text="opt.percentage + '% (' + opt.votes + ')'"></span>
              </button>
            </template>
            <div class="fp-spark-meta d-flex align-items-center justify-content-between flex-wrap gap-2">
              <span x-text="spark.total_votes + (spark.total_votes === 1 ? ' family vote' : ' family votes')"></span>
              <span x-show="spark.user_vote_index !== null">Tap another option anytime to change your vote</span>
            </div>
          </div>
        </template>

        <!-- Action Toolbar (≥44px tap targets, ≥8px gaps) -->
        <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap pt-1">
          <button type="button"
                  class="btn btn-outline-secondary rounded-pill px-3 fp-spark-btn-action d-inline-flex align-items-center gap-2"
                  @click="showReplies = !showReplies"
                  :aria-expanded="showReplies.toString()">
            <i class="bi bi-chat-dots-fill" aria-hidden="true"></i>
            <span x-text="spark.total_replies + (spark.total_replies === 1 ? ' Reply' : ' Replies')"></span>
          </button>

          <a :href="spark.whatsapp_url"
             target="_blank"
             rel="noopener noreferrer"
             class="btn btn-success rounded-pill px-3 fp-spark-btn-action d-inline-flex align-items-center gap-2 text-white">
            <i class="bi bi-whatsapp" aria-hidden="true"></i>
            <span>Share to Family WhatsApp</span>
          </a>
        </div>

        <!-- Aggregated Living Replies Drawer (Smooth Alpine Collapse) -->
        <div x-show="showReplies" x-collapse>
          <div class="pt-2 border-top d-flex flex-column gap-2">

            <!-- State 3: Empty Replies State -->
            <template x-if="!spark.replies || spark.replies.length === 0">
              <div class="p-3 rounded-3 text-center fp-spark-reply-bubble">
                <p class="mb-1 fp-spark-empty-title">No family replies yet.</p>
                <p class="mb-0 fp-spark-empty-sub">Start the conversation below—your reply stays inside this single Living Spark Card.</p>
              </div>
            </template>

            <!-- Aggregated Replies List -->
            <template x-for="reply in spark.replies" :key="reply.id">
              <div class="p-3 fp-spark-reply-bubble d-flex align-items-start gap-3">
                <img :src="reply.author_avatar || '/resources/images/profile/avatarM.png'"
                     alt=""
                     class="rounded-circle flex-shrink-0 object-fit-cover"
                     style="width: 40px; height: 40px;">
                <div class="min-w-0 flex-grow-1">
                  <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap">
                    <div class="d-flex align-items-center gap-2 min-w-0">
                      <span class="fw-bold fp-spark-reply-author" style="overflow-wrap: anywhere;" x-text="reply.author_name"></span>
                      <span class="fp-spark-reply-edited" x-show="reply.updated_at">(edited)</span>
                    </div>
                    <template x-if="spark.current_user_id && String(reply.user_id) === String(spark.current_user_id)">
                      <div class="d-flex align-items-center gap-2 flex-shrink-0">
                        <button type="button"
                                class="btn btn-sm btn-outline-secondary rounded-pill px-3 fp-spark-btn-action d-inline-flex align-items-center gap-1"
                                @click="startEditReply(reply)"
                                :disabled="editingReplyId === reply.id || deletingReplyId === reply.id"
                                aria-label="Edit reply"
                                title="Edit your reply">
                          <i class="bi bi-pencil" aria-hidden="true"></i>
                          <span>Edit</span>
                        </button>
                        <button type="button"
                                class="btn btn-sm btn-outline-danger rounded-pill px-3 fp-spark-btn-action fp-spark-delete-btn d-inline-flex align-items-center gap-1"
                                @click="deleteReply(reply)"
                                :disabled="deletingReplyId === reply.id"
                                aria-label="Delete reply"
                                title="Delete your reply">
                          <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true" x-show="deletingReplyId === reply.id"></span>
                          <i class="bi bi-trash" aria-hidden="true" x-show="deletingReplyId !== reply.id"></i>
                          <span x-text="deletingReplyId === reply.id ? 'Deleting...' : 'Delete'"></span>
                        </button>
                      </div>
                    </template>
                  </div>

                  <!-- Display Mode -->
                  <template x-if="editingReplyId !== reply.id">
                    <p class="mb-0 mt-1 fp-spark-reply-body" style="overflow-wrap: anywhere;" x-html="formatSparkReplyBody(reply.body)"></p>
                  </template>

                  <!-- Inline Edit Mode -->
                  <template x-if="editingReplyId === reply.id">
                    <form @submit.prevent="saveEditReply(reply)" class="mt-2 d-flex flex-column gap-2">
                      @include('csrf')
                      <label :for="'sparkEditInput_' + reply.id" class="visually-hidden">Edit your reply</label>
                      <input :id="'sparkEditInput_' + reply.id"
                             type="text"
                             class="form-control rounded-pill px-3"
                             style="min-height: 44px;"
                             maxlength="500"
                             x-model="editReplyText"
                             :disabled="savingEditReplyId === reply.id"
                             required>
                      <div class="d-flex align-items-center gap-2 flex-wrap">
                        <button type="submit"
                                class="btn btn-danger rounded-pill px-3 fw-semibold fp-spark-btn-action d-inline-flex align-items-center gap-2 text-white"
                                :disabled="savingEditReplyId === reply.id || editReplyText.trim() === ''">
                          <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true" x-show="savingEditReplyId === reply.id"></span>
                          <span x-text="savingEditReplyId === reply.id ? 'Saving...' : 'Save'"></span>
                        </button>
                        <button type="button"
                                class="btn btn-outline-secondary rounded-pill px-3 fp-spark-btn-action"
                                @click="cancelEditReply()"
                                :disabled="savingEditReplyId === reply.id">
                          Cancel
                        </button>
                      </div>
                    </form>
                  </template>
                </div>
              </div>
            </template>

            <!-- Inline Reply Form with @Mention Autocomplete & Emoji Studio Picker (Universal CSRF + Universal Button Spinner) -->
            <div class="position-relative mt-1" style="overflow: visible;">
              <!-- Emoji Picker Popup (Standard + Living 3D + Me Stickers) -->
              <div x-show="sparkEmojiOpen"
                   x-cloak
                   x-transition.opacity.duration.120ms
                   @click.outside="sparkEmojiOpen = false"
                   @keydown.escape.window="sparkEmojiOpen = false"
                   role="dialog"
                   aria-label="Choose an emoji"
                   data-testid="spark-emoji-picker"
                   class="comment-picker comment-picker--emoji">
                <!-- Fitzpatrick Skin Tone Palette -->
                <div :class="sparkEmojiTab === 'me' ? 'd-none' : 'd-flex'"
                     class="align-items-center justify-content-between px-2 py-1 border-bottom mb-1 bg-light rounded"
                     role="toolbar"
                     aria-label="Spark emoji skin tone diversity selector">
                  <span class="text-muted fw-semibold" style="font-size: 0.68rem;">Skin:</span>
                  <div class="d-flex align-items-center gap-1">
                    <template x-for="st in sparkSkinTones" :key="st.tone">
                      <button type="button"
                              class="btn btn-sm p-0 border-0 rounded-circle"
                              :class="sparkSkinTone === st.tone ? 'shadow-sm border border-primary' : 'opacity-75'"
                              style="font-size: 0.82rem; width: 22px; height: 22px; display: inline-flex; align-items: center; justify-content: center; cursor: pointer;"
                              :title="st.label"
                              :aria-label="st.label"
                              @click.stop="setSparkSkinTone(st.tone)"
                              x-text="st.swatch"></button>
                    </template>
                  </div>
                </div>

                <div class="comment-emoji-tabs" role="tablist" aria-label="Emoji type">
                  <button type="button" class="comment-emoji-tab" role="tab"
                          :class="sparkEmojiTab === 'standard' ? 'active' : ''"
                          :aria-selected="sparkEmojiTab === 'standard' ? 'true' : 'false'"
                          @click.stop="sparkEmojiTab = 'standard'">😀 Standard</button>
                  <button type="button" class="comment-emoji-tab" role="tab"
                          :class="sparkEmojiTab === 'living' ? 'active' : ''"
                          :aria-selected="sparkEmojiTab === 'living' ? 'true' : 'false'"
                          @click.stop="sparkEmojiTab = 'living'">✨ Living</button>
                  <button type="button" class="comment-emoji-tab" role="tab"
                          :class="sparkEmojiTab === 'me' ? 'active' : ''"
                          :aria-selected="sparkEmojiTab === 'me' ? 'true' : 'false'"
                          @click.stop="openSparkMeTab()">🙋 Me</button>
                </div>

                <template x-if="sparkEmojiOpen && sparkEmojiTab === 'me'">
                  <div class="me-sticker-grid me-sticker-grid--comment">
                    <span class="me-sticker-hint" x-show="sparkMeStickers && sparkMeStickers.available">Your avatar comes from <a href="/member/emoji-studio">Emoji Studio</a>.</span>
                    <span class="text-muted small" x-show="!sparkMeStickers && !sparkMeStickersError">Loading your avatar…</span>
                    <span class="text-muted small" x-show="sparkMeStickersError">Could not load your avatar.</span>
                    <template x-if="sparkMeStickers && !sparkMeStickers.available">
                      <a href="/member/emoji-studio" class="btn btn-sm btn-warning rounded-pill fw-semibold me-sticker-unlock">🎨 Design your avatar in Emoji Studio</a>
                    </template>
                    <template x-for="st in (sparkMeStickers && sparkMeStickers.available ? sparkMeStickers.stickers : [])" :key="st.reaction">
                      <button type="button" class="me-sticker-btn" :title="st.label" :aria-label="'Add my avatar: ' + st.label"
                              @click="selectSparkMeSticker(st.token, st.url, st.label)">
                        <img :src="st.url" width="52" height="52" alt="" loading="lazy">
                        <span x-text="st.label"></span>
                      </button>
                    </template>
                  </div>
                </template>

                <div class="comment-emoji-grid" x-show="sparkEmojiTab === 'standard'">
                  <template x-for="emoji in sparkEmojiPalette" :key="emoji">
                    <button type="button" class="comment-emoji-btn"
                            @click="insertSparkEmoji(emoji)"
                            :aria-label="'Insert ' + emoji"
                            x-text="emoji"></button>
                  </template>
                </div>

                <template x-if="sparkEmojiOpen && sparkEmojiTab === 'living'">
                  <div class="comment-living-grid">
                    <template x-for="le in sparkLivingPalette" :key="le.id">
                      <button type="button" class="comment-living-btn" :data-emoji-id="le.id"
                              @click="insertSparkLivingEmoji(le.id)"
                              :title="le.title"
                              :aria-label="'Insert living emoji ' + le.title">
                        <img :src="'/public/img/emoji/' + le.id + '.svg?v=20261107a'" :alt="le.title" width="38" height="38" loading="lazy" class="atg-3d-emoji">
                      </button>
                    </template>
                  </div>
                </template>
              </div>

              <!-- @Mention Autocomplete Dropdown -->
              <div x-show="sparkMentionOpen && sparkMentionMatches.length > 0"
                   x-cloak
                   x-transition.opacity.duration.100ms
                   @click.outside="sparkMentionOpen = false"
                   role="listbox"
                   aria-label="Mention a family member"
                   class="mention-autocomplete shadow-lg">
                <div class="mention-autocomplete__header d-flex align-items-center justify-content-between px-2 py-1">
                  <span style="font-size: 0.72rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">Mention a family member</span>
                  <span style="font-size: 0.7rem;">&uarr;&darr; &bull; Enter</span>
                </div>
                <div class="mention-autocomplete__list">
                  <template x-for="(m, idx) in sparkMentionMatches" :key="m.id">
                    <button type="button"
                            class="mention-autocomplete__item d-flex align-items-center gap-2 w-100 text-start px-2 py-1.5 border-0"
                            :class="{ 'mention-autocomplete__item--active': sparkMentionIndex === idx }"
                            @click="selectSparkMention(m)"
                            @mouseenter="sparkMentionIndex = idx"
                            :aria-selected="sparkMentionIndex === idx">
                      <img :src="m.img ? ((m.img.startsWith('/') || m.img.startsWith('http')) ? m.img : '/resources/images/profile/' + m.img) : '/resources/images/profile/avatarM.png'"
                           alt="" class="rounded-circle flex-shrink-0" width="26" height="26" style="object-fit: cover;">
                      <div class="flex-grow-1 min-w-0">
                        <span class="mention-autocomplete__name text-truncate d-block" x-text="m.firstName + ' ' + m.lastName"></span>
                      </div>
                      <span class="badge rounded-pill mention-autocomplete__badge flex-shrink-0">Family</span>
                    </button>
                  </template>
                </div>
              </div>

              <!-- Selected Me-Sticker Preview Chip -->
              <div x-show="sparkSticker" x-cloak class="comment-composer__gif comment-composer__sticker mb-2">
                <img :src="sparkSticker?.url || null" :alt="'My avatar: ' + (sparkSticker?.label || '')" width="64" height="64" style="display:block; width:64px; height:64px;">
                <button type="button" @click="sparkSticker = null" aria-label="Remove sticker">
                  <i class="bi bi-x-lg"></i>
                </button>
              </div>

              <form @submit.prevent="submitReply()" class="d-flex align-items-stretch gap-2">
                @include('csrf')
                <label for="sparkReplyInput" class="visually-hidden">Write a family reply</label>
                <input id="sparkReplyInput"
                       type="text"
                       class="form-control rounded-pill px-3"
                       style="min-height: 44px;"
                       maxlength="500"
                       placeholder="Reply or @tag someone..."
                       x-model="replyText"
                       @input="handleSparkReplyInput($event)"
                       @keydown="handleSparkReplyKeydown($event)"
                       :disabled="submittingReply">
                <button type="button"
                        class="btn btn-outline-secondary rounded-pill fp-spark-btn-action d-inline-flex align-items-center justify-content-center"
                        style="min-width: 44px; min-height: 44px;"
                        @click.stop="sparkEmojiOpen = !sparkEmojiOpen"
                        :aria-expanded="sparkEmojiOpen ? 'true' : 'false'"
                        data-testid="spark-emoji-btn"
                        title="Add Emoji - Standard, Living 3D & Me stickers"
                        aria-label="Add emoji">
                  <i class="bi bi-emoji-smile" aria-hidden="true"></i>
                </button>
                <button type="submit"
                        class="btn btn-danger rounded-pill px-4 fw-semibold fp-spark-btn-action d-inline-flex align-items-center justify-content-center gap-2 text-white"
                        :disabled="submittingReply || (replyText.trim() === '' && !sparkSticker)">
                  <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true" x-show="submittingReply"></span>
                  <span x-text="submittingReply ? 'Sending...' : 'Reply'"></span>
                </button>
              </form>
            </div>
          </div>
        </div>
      </div>
    </template>
  </div>

  <!-- "Spark a Question" Modal (WCAG Focus Trap + Universal CSRF + Spinner) -->
  <div x-show="showCreateModal"
       x-trap.noscroll="showCreateModal"
       @keydown.escape.window="showCreateModal = false"
       :class="showCreateModal ? 'd-flex' : 'd-none'"
       class="position-fixed top-0 start-0 w-100 h-100 align-items-center justify-content-center p-3"
       style="background: rgba(15, 23, 42, 0.72); z-index: 1080;"
       role="dialog"
       aria-modal="true"
       aria-labelledby="sparkCreateModalTitle">
    <div class="card shadow-lg w-100 fp-spark-card" style="max-width: 520px;" @click.outside="showCreateModal = false">
      <div class="fp-spark-header px-4 py-3 d-flex align-items-center justify-content-between gap-2">
        <h3 id="sparkCreateModalTitle" class="mb-0 fp-spark-modal-title">Spark a Family Question</h3>
        <button type="button"
                class="btn-close btn-close-white fp-spark-btn-action"
                aria-label="Close modal"
                @click="showCreateModal = false"></button>
      </div>
      <form @submit.prevent="createSpark()" class="card-body p-4 d-flex flex-column gap-3">
        @include('csrf')
        <template x-if="createErrorMessage">
          <div class="alert alert-danger py-2 px-3 mb-0 fw-semibold rounded-3" style="font-size: var(--text-sm, 0.875rem);" role="alert" x-text="createErrorMessage"></div>
        </template>
        <div>
          <label for="sparkTitleInput" class="form-label fp-spark-modal-label">Headline</label>
          <input id="sparkTitleInput"
                 type="text"
                 class="form-control"
                 style="min-height: 44px;"
                 maxlength="140"
                 required
                 placeholder="e.g. Best Family Holiday Memory"
                 x-model="newSparkTitle">
        </div>
        <div>
          <label for="sparkPromptInput" class="form-label fp-spark-modal-label">Your Question</label>
          <textarea id="sparkPromptInput"
                    class="form-control"
                    rows="3"
                    maxlength="500"
                    required
                    placeholder="Ask something that gets everyone talking..."
                    x-model="newSparkPrompt"></textarea>
        </div>
        <div>
          <label for="sparkOptionsInput" class="form-label fp-spark-modal-label">Optional Quick Poll Choices (comma-separated, up to 4)</label>
          <input id="sparkOptionsInput"
                 type="text"
                 class="form-control"
                 style="min-height: 44px;"
                 placeholder="e.g. Beach, Countryside, City Break"
                 x-model="newSparkOptions">
        </div>
        <div class="d-flex align-items-center justify-content-end gap-2 pt-2">
          <button type="button"
                  class="btn btn-outline-secondary rounded-pill px-3 fp-spark-btn-action"
                  @click="showCreateModal = false">Cancel</button>
          <button type="submit"
                  class="btn btn-danger rounded-pill px-4 fw-semibold fp-spark-btn-action d-inline-flex align-items-center gap-2 text-white"
                  :disabled="submittingCreate">
            <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true" x-show="submittingCreate"></span>
            <span x-text="submittingCreate ? 'Publishing...' : 'Publish Spark'"></span>
          </button>
        </div>
      </form>
    </div>
  </div>
</section>

