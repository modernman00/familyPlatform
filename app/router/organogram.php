<?php

$router->map('GET', '/getSingleMemberData', 'App\model\SingleCustomerData@getCustomerData', 'getSingleMemberData');

$router->map('GET', '/organogram/[*:id]', 'App\controller\members\Organogram@index', 'App\controller\members\Organogram@index', 'MEMBERS_ORGANOGRAM');
$router->map('GET', '/organogram', 'App\controller\members\Organogram@index', 'App\controller\members\Organogram@index_default', 'MEMBERS_ORGANOGRAM_DEFAULT');

$router->map('GET', '/familyStudio/[a:id]', 'App\controller\members\Organogram@familyStudio', 'App\controller\members\Organogram@familyStudio', 'MEMBERS_FAMILY_STUDIO');
$router->map('GET', '/familyStudio', 'App\controller\members\Organogram@familyStudio', 'App\controller\members\Organogram@familyStudio_default', 'MEMBERS_FAMILY_STUDIO_DEFAULT');

// JSON API Endpoints for 6-Gen Interactive Graph & Slide-Out Dossier
$router->map('GET', '/member/organogram/data/[*:id]', 'App\controller\members\Organogram@getGraphData', 'MEMBER_ORGANOGRAM_DATA');
$router->map('GET', '/member/organogram/node/[*:id]', 'App\controller\members\Organogram@getNodeDetails', 'MEMBER_ORGANOGRAM_NODE_DETAILS');
$router->map('POST', '/member/organogram/editor/partner', 'App\controller\members\OrganogramEditorController@addPartner', 'MEMBER_ORGANOGRAM_ADD_PARTNER');
$router->map('POST', '/member/organogram/editor/child', 'App\controller\members\OrganogramEditorController@addChild', 'MEMBER_ORGANOGRAM_ADD_CHILD');
$router->map('POST', '/member/organogram/editor/parents', 'App\controller\members\OrganogramEditorController@addParents', 'MEMBER_ORGANOGRAM_ADD_PARENTS');
$router->map('POST', '/member/organogram/editor/sibling', 'App\controller\members\OrganogramEditorController@addSibling', 'MEMBER_ORGANOGRAM_ADD_SIBLING');
$router->map('POST', '/member/organogram/editor/uncle-aunt', 'App\controller\members\OrganogramEditorController@addUncleAunt', 'MEMBER_ORGANOGRAM_ADD_UNCLE_AUNT');
$router->map('POST', '/member/organogram/editor/aunt-uncle', 'App\controller\members\OrganogramEditorController@addUncleAunt', 'MEMBER_ORGANOGRAM_ADD_AUNT_UNCLE_ALIAS');
$router->map('POST', '/member/organogram/editor/in-law', 'App\controller\members\OrganogramEditorController@addInLaw', 'MEMBER_ORGANOGRAM_ADD_IN_LAW');
$router->map('POST', '/member/organogram/editor/inlaw', 'App\controller\members\OrganogramEditorController@addInLaw', 'MEMBER_ORGANOGRAM_ADD_INLAW_ALIAS');
$router->map('POST', '/member/organogram/editor/relationship-request', 'App\controller\members\OrganogramEditorController@resolveRelationshipRequest', 'MEMBER_ORGANOGRAM_RESOLVE_RELATIONSHIP_REQUEST');
$router->map('POST', '/member/organogram/editor/fill-placeholder', 'App\controller\members\OrganogramEditorController@fillPlaceholder', 'MEMBER_ORGANOGRAM_FILL_PLACEHOLDER');
$router->map('POST', '/member/organogram/editor/member-lookup', 'App\controller\members\OrganogramEditorController@lookupMember', 'MEMBER_ORGANOGRAM_MEMBER_LOOKUP');
$router->map('POST', '/member/organogram/editor/member-link', 'App\controller\members\OrganogramEditorController@linkMember', 'MEMBER_ORGANOGRAM_MEMBER_LINK');
$router->map('POST', '/member/organogram/editor/update', 'App\controller\members\OrganogramEditorController@updateNode', 'MEMBER_ORGANOGRAM_UPDATE_NODE');
$router->map('POST', '/member/organogram/editor/set-gender', 'App\controller\members\OrganogramEditorController@setGender', 'MEMBER_ORGANOGRAM_SET_GENDER');
$router->map('POST', '/member/organogram/editor/delete', 'App\controller\members\OrganogramEditorController@deleteNode', 'MEMBER_ORGANOGRAM_DELETE_NODE');
$router->map('POST', '/member/organogram/node/voice-capsule', 'App\controller\members\OrganogramEditorController@uploadVoiceCapsule', 'MEMBER_ORGANOGRAM_UPLOAD_VOICE_CAPSULE');
$router->map('POST', '/member/organogram/node/delete-voice-capsule', 'App\controller\members\OrganogramEditorController@deleteVoiceCapsule', 'MEMBER_ORGANOGRAM_DELETE_VOICE_CAPSULE');
$router->map('POST', '/member/organogram/node/dna-makeup', 'App\controller\members\OrganogramEditorController@saveNodeDnaMakeup', 'MEMBER_ORGANOGRAM_SAVE_DNA_MAKEUP');
$router->map('POST', '/api/claim-family-node', 'App\controller\members\Organogram@claimNode', 'API_CLAIM_FAMILY_NODE');
$router->map('POST', '/api/dismiss-claim-node', 'App\controller\members\Organogram@dismissClaimNode', 'API_DISMISS_CLAIM_NODE');
$router->map('POST', '/api/family-tree/prompt-build', 'App\controller\members\Organogram@promptBuildTree', 'API_FAMILY_TREE_PROMPT_BUILD');
$router->map('GET', '/member/organogram/export-poster/[*:id]', 'App\controller\members\Organogram@exportDynastyPoster', 'MEMBER_ORGANOGRAM_EXPORT_POSTER');
$router->map('GET', '/member/organogram/export-poster', 'App\controller\members\Organogram@exportDynastyPoster', 'MEMBER_ORGANOGRAM_EXPORT_POSTER_DEFAULT');

// Headless Kinship REST API (API-Key Protected)
$router->map('GET', '/api/v1/kinship/tree/[*:id]', 'App\controller\api\KinshipApiController@getTree', 'API_V1_KINSHIP_TREE');
$router->map('GET', '/api/v1/kinship/tree', 'App\controller\api\KinshipApiController@getTree', 'API_V1_KINSHIP_TREE_DEFAULT');
$router->map('POST', '/api/v1/admin/api-keys', 'App\controller\api\KinshipApiController@provisionKey', 'API_V1_ADMIN_PROVISION_KEY');

// Gamified Lineage Quests & WhatsApp Flywheel
$router->map('GET', '/api/lineage/quests', 'App\controller\members\LineageQuestController@getQuests', 'API_LINEAGE_QUESTS');
$router->map('POST', '/api/lineage/quest-token', 'App\controller\members\LineageQuestController@generateQuestToken', 'API_LINEAGE_QUEST_TOKEN');

// Autonomous Constellation Alignment & Cross-Studio Lineage Merging
$router->map('GET', '/member/organogram/constellation-matches', 'App\controller\members\OrganogramEditorController@getConstellationMatches', 'MEMBER_ORGANOGRAM_CONSTELLATION_MATCHES');
$router->map('POST', '/member/organogram/editor/constellation-merge', 'App\controller\members\OrganogramEditorController@mergeConstellation', 'MEMBER_ORGANOGRAM_CONSTELLATION_MERGE');
$router->map('POST', '/member/organogram/editor/constellation-dismiss', 'App\controller\members\OrganogramEditorController@dismissConstellation', 'MEMBER_ORGANOGRAM_CONSTELLATION_DISMISS');

// Unplaced Kin Staging & Guided Relational Placement
$router->map('POST', '/member/organogram/editor/connect-unplaced-member', 'App\controller\members\OrganogramEditorController@connectUnplacedMember', 'MEMBER_ORGANOGRAM_CONNECT_UNPLACED_MEMBER');

// Family Tree Viewers Tracking & Granular Per-Person Access Control
$router->map('GET', '/member/organogram/tree-viewers', 'App\controller\members\Organogram@getTreeViewers', 'MEMBER_ORGANOGRAM_TREE_VIEWERS');
$router->map('GET', '/member/organogram/access-settings', 'App\controller\members\Organogram@getAccessSettings', 'MEMBER_ORGANOGRAM_ACCESS_SETTINGS');
$router->map('POST', '/member/organogram/access-settings', 'App\controller\members\Organogram@saveAccessPolicy', 'MEMBER_ORGANOGRAM_SAVE_ACCESS_POLICY');
$router->map('POST', '/member/organogram/access-rule', 'App\controller\members\Organogram@setPersonAccessRule', 'MEMBER_ORGANOGRAM_SET_PERSON_ACCESS_RULE');

// Phase 3: Living Portraits Consent & Cached Landmark Endpoints
$router->map('GET', '/member/organogram/portrait-asset/[*:nodeId]', 'App\controller\members\LivingPortraitController@show', 'MEMBER_ORGANOGRAM_PORTRAIT_ASSET_SHOW');
$router->map('POST', '/member/organogram/portrait-consent', 'App\controller\members\LivingPortraitController@updateConsent', 'MEMBER_ORGANOGRAM_PORTRAIT_CONSENT');
$router->map('POST', '/member/organogram/portrait-landmarks', 'App\controller\members\LivingPortraitController@saveLandmarks', 'MEMBER_ORGANOGRAM_PORTRAIT_LANDMARKS');




