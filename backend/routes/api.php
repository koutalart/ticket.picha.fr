<?php

use HiEvents\Http\Actions\EventFeedback\ExportEventFeedbackAction;
use HiEvents\Http\Actions\EventFeedback\SubmitEventFeedbackActionPublic;
use HiEvents\Http\Actions\EventPresence\SubmitEventPresenceActionPublic;
use HiEvents\Http\Actions\Social\AppendSocialMediaChunkAction;
use HiEvents\Http\Actions\Social\CompleteSocialMediaUploadAction;
use HiEvents\Http\Actions\Social\GetSocialCommentsAction;
use HiEvents\Http\Actions\Social\GetSocialFeedAction;
use HiEvents\Http\Actions\Social\GetSocialMediaActionPublic;
use HiEvents\Http\Actions\Social\GetSocialMediaContentAction;
use HiEvents\Http\Actions\Social\GetSocialStoriesAction;
use HiEvents\Http\Actions\Social\ReceiveMetaWebhookActionPublic;
use HiEvents\Http\Actions\Social\ReplyToSocialCommentAction;
use HiEvents\Http\Actions\Social\StartSocialMediaUploadAction;
use HiEvents\Http\Actions\Social\SuggestSocialCommentReplyAction;
use HiEvents\Http\Actions\Social\VerifyMetaWebhookActionPublic;
use HiEvents\Services\Domain\Social\Media\SocialMediaUrlGenerator;
use HiEvents\Http\Actions\Social\CancelSocialPostAction;
use HiEvents\Http\Actions\Social\ConnectMetaPageAction;
use HiEvents\Http\Actions\Social\CreateSocialPostsAction;
use HiEvents\Http\Actions\Social\DeleteSocialPostAction;
use HiEvents\Http\Actions\Social\DisconnectSocialConnectionAction;
use HiEvents\Http\Actions\Social\GetMetaLoginUrlAction;
use HiEvents\Http\Actions\Social\GetPendingMetaPagesAction;
use HiEvents\Http\Actions\Social\GetSocialConnectionAction;
use HiEvents\Http\Actions\Social\GetSocialPostsAction;
use HiEvents\Http\Actions\Social\HandleMetaOAuthCallbackActionPublic;
use HiEvents\Http\Actions\Social\RequestSocialPostChangesAction;
use HiEvents\Http\Actions\Social\ScheduleSocialPostAction;
use HiEvents\Http\Actions\Social\UpdateSocialPostAction;
use HiEvents\Http\Actions\Sms\GetOrganizerSmsSettingsAction;
use HiEvents\Http\Actions\Sms\UpdateOrganizerSmsSettingsAction;
use HiEvents\Http\Actions\Sms\RegenerateSmsWebhookSigningKeyAction;
use HiEvents\Http\Actions\Sms\TestSmsConnectionAction;
use HiEvents\Http\Actions\Sms\GetSmsConversationsAction;
use HiEvents\Http\Actions\Sms\GetSmsUnreadCountAction;
use HiEvents\Http\Actions\Sms\GetSmsConversationAction;
use HiEvents\Http\Actions\Sms\UpdateSmsConversationAction;
use HiEvents\Http\Actions\Sms\SendSmsReplyAction;
use HiEvents\Http\Actions\Sms\HttpSmsIncomingWebhookAction;
use HiEvents\Http\Actions\Chatwoot\ChatwootIncomingWebhookAction;
use HiEvents\Http\Actions\Sms\GetSmsCampaignsAction;
use HiEvents\Http\Actions\Sms\GetSmsCampaignRecipientsAction;
use HiEvents\Http\Actions\Sms\RegenerateSmsDraftAction;
use HiEvents\Http\Actions\Sms\PreviewSmsAssistantAction;
use HiEvents\Http\Actions\Sms\StartSmsHistoryImportAction;
use HiEvents\Http\Actions\Sms\GetSmsReplyTemplatesAction;
use HiEvents\Http\Actions\Sms\CreateSmsReplyTemplateAction;
use HiEvents\Http\Actions\Sms\UpdateSmsReplyTemplateAction;
use HiEvents\Http\Actions\Sms\DeleteSmsReplyTemplateAction;
use HiEvents\Http\Actions\Sms\GetSmsLineKeywordsAction;
use HiEvents\Http\Actions\Sms\CreateSmsLineKeywordAction;
use HiEvents\Http\Actions\Sms\UpdateSmsLineKeywordAction;
use HiEvents\Http\Actions\Sms\DeleteSmsLineKeywordAction;
use HiEvents\Http\Actions\Sms\GetSmsOptOutsAction;
use HiEvents\Http\Actions\Sms\ExportSmsSubscriptionsAction;
use HiEvents\Http\Actions\Sms\GetSmsSubscriptionsAction;
use HiEvents\Http\Actions\Sms\SubscribeToSmsListPublicAction;
use HiEvents\Http\Actions\Sms\Team\DeleteOrganizerTeamContactAction;
use HiEvents\Http\Actions\Sms\Team\GetOrganizerTeamContactsAction;
use HiEvents\Http\Actions\Sms\Team\SaveOrganizerTeamContactAction;
use HiEvents\Http\Actions\Events\DailyReport\GetEventDailyReportAction;
use HiEvents\Http\Actions\Events\DailyReport\UpdateEventDailyReportAction;
use HiEvents\Http\Actions\Sms\AddSmsOptOutAction;
use HiEvents\Http\Actions\Sms\RemoveSmsOptOutAction;
use HiEvents\Http\Actions\Sms\GetSmsRemindersAction;
use HiEvents\Http\Actions\Sms\ScheduleSmsReminderAction;
use HiEvents\Http\Actions\Sms\PreviewSmsReminderAction;
use HiEvents\Http\Actions\Sms\CancelSmsReminderAction;
use HiEvents\Http\Actions\Sms\UpdateSmsReminderAction;
use HiEvents\Http\Actions\Accounts\CreateAccountAction;
use HiEvents\Http\Actions\Accounts\GetAccountAction;
use HiEvents\Http\Actions\Accounts\Stripe\CreateStripeConnectAccountAction;
use HiEvents\Http\Actions\Accounts\Stripe\GetStripeConnectAccountsAction;
use HiEvents\Http\Actions\Accounts\UpdateAccountAction;
use HiEvents\Http\Actions\Accounts\Vat\GetAccountVatSettingAction;
use HiEvents\Http\Actions\Accounts\Vat\UpsertAccountVatSettingAction;
use HiEvents\Http\Actions\Affiliates\CreateAffiliateAction;
use HiEvents\Http\Actions\Affiliates\DeleteAffiliateAction;
use HiEvents\Http\Actions\Affiliates\ExportAffiliatesAction;
use HiEvents\Http\Actions\Affiliates\GetAffiliateAction;
use HiEvents\Http\Actions\Affiliates\GetAffiliatesAction;
use HiEvents\Http\Actions\Affiliates\UpdateAffiliateAction;
use HiEvents\Http\Actions\Attendees\Attendance\AddAttendeeGuestActionPublic;
use HiEvents\Http\Actions\Attendees\Attendance\CancelAttendeeAttendanceActionPublic;
use HiEvents\Http\Actions\Attendees\Attendance\ConfirmAttendeeAttendanceActionPublic;
use HiEvents\Http\Actions\Attendees\Attendance\GetAttendeeAttendanceActionPublic;
use HiEvents\Http\Actions\Attendees\Attendance\RequestAttendanceAccessCodeActionPublic;
use HiEvents\Http\Actions\Attendees\Attendance\VerifyAttendanceAccessCodeActionPublic;
use HiEvents\Http\Actions\Common\GetServerTimeActionPublic;
use HiEvents\Http\Actions\Attendees\CheckInAttendeeAction;
use HiEvents\Http\Actions\Attendees\CreateAttendeeAction;
use HiEvents\Http\Actions\Attendees\EditAttendeeAction;
use HiEvents\Http\Actions\Attendees\ExportAttendeesAction;
use HiEvents\Http\Actions\Attendees\ExportAttendeeEntryControlListAction;
use HiEvents\Http\Actions\Attendees\GetAttendeeAction;
use HiEvents\Http\Actions\Attendees\GetAttendeeActionPublic;
use HiEvents\Http\Actions\Organizers\Settings\TestMetaConversionsApiAction;
use HiEvents\Http\Actions\Loyalty\EnrollLoyaltyCardPublicAction;
use HiEvents\Http\Actions\Loyalty\GetContactLoyaltyCardAction;
use HiEvents\Http\Actions\Loyalty\GetLoyaltyApplePassPublicAction;
use HiEvents\Http\Actions\Loyalty\GetLoyaltyCardQrPublicAction;
use HiEvents\Http\Actions\Loyalty\GetLoyaltyGooglePassPublicAction;
use HiEvents\Http\Actions\Loyalty\GetLoyaltyProgramAction;
use HiEvents\Http\Actions\Loyalty\GetLoyaltyProgramPublicAction;
use HiEvents\Http\Actions\Loyalty\StampLoyaltyCardAction;
use HiEvents\Http\Actions\Loyalty\UpsertLoyaltyProgramAction;
use HiEvents\Http\Actions\QrCampaigns\CreateQrCampaignAction;
use HiEvents\Http\Actions\QrCampaigns\DeleteQrCampaignAction;
use HiEvents\Http\Actions\QrCampaigns\GetQrCampaignsAction;
use HiEvents\Http\Actions\QrCampaigns\UpdateQrCampaignAction;
use HiEvents\Http\Actions\QrLinks\CreateQrLinkAction;
use HiEvents\Http\Actions\QrLinks\DeleteQrLinkAction;
use HiEvents\Http\Actions\QrLinks\GetQrLinksAction;
use HiEvents\Http\Actions\QrLinks\GetQrLinkPosterAction;
use HiEvents\Http\Actions\QrLinks\GetQrLinkStatsAction;
use HiEvents\Http\Actions\QrLinks\Public\GetQrLinkPublicAction;
use HiEvents\Http\Actions\QrLinks\Public\RecordQrLinkVisitPublicAction;
use HiEvents\Http\Actions\Meta\Public\TrackMetaPageEventActionPublic;
use HiEvents\Http\Actions\Contacts\Public\RecordContactLinkVisitPublicAction;
use HiEvents\Http\Actions\QrLinks\UpdateQrLinkAction;
use HiEvents\Http\Actions\Tickets\GetAttendeeTicketImageActionPublic;
use HiEvents\Http\Actions\Tickets\GetEventTicketPreviewImageAction;
use HiEvents\Http\Actions\Attendees\GetAttendeesAction;
use HiEvents\Http\Actions\Attendees\PartialEditAttendeeAction;
use HiEvents\Http\Actions\Attendees\ResendAttendeeTicketAction;
use HiEvents\Http\Actions\Auth\AcceptInvitationAction;
use HiEvents\Http\Actions\Auth\ForgotPasswordAction;
use HiEvents\Http\Actions\Auth\GetUserInvitationAction;
use HiEvents\Http\Actions\Auth\LoginAction;
use HiEvents\Http\Actions\Auth\LogoutAction;
use HiEvents\Http\Actions\Auth\RefreshTokenAction;
use HiEvents\Http\Actions\Auth\ResetPasswordAction;
use HiEvents\Http\Actions\Auth\ValidateResetPasswordTokenAction;
use HiEvents\Http\Actions\BoxOffice\CheckInBoxOfficeAttendeeAction;
use HiEvents\Http\Actions\BoxOffice\CreateBoxOfficeSaleAction;
use HiEvents\Http\Actions\BoxOffice\GetBoxOfficeContextAction;
use HiEvents\Http\Actions\EventViewers\GetViewerEventsAction;
use HiEvents\Http\Actions\BoxOffice\GetBoxOfficeProductsAction;
use HiEvents\Http\Actions\BoxOffice\GetBoxOfficeSalesAction;
use HiEvents\Http\Actions\BoxOffice\GetBoxOfficeStatsAction;
use HiEvents\Http\Actions\BoxOffice\GetBoxOfficeTicketPdfAction;
use HiEvents\Http\Actions\BoxOffice\Operators\CreateBoxOfficeOperatorAction;
use HiEvents\Http\Actions\BoxOffice\Operators\GetBoxOfficeOperatorsAction;
use HiEvents\Http\Actions\BoxOffice\Operators\UpdateBoxOfficeOperatorAction;
use HiEvents\Http\Actions\BoxOffice\GetBoxOfficeTicketZplAction;
use HiEvents\Http\Actions\BoxOffice\PrintBoxOfficeZplAction;
use HiEvents\Http\Actions\BoxOffice\PrintRelay\AcknowledgeKioskPrintJobAction;
use HiEvents\Http\Actions\BoxOffice\PrintRelay\EnqueueKioskPrintJobsAction;
use HiEvents\Http\Actions\BoxOffice\PrintRelay\GenerateKioskPrintRelayTokenAction;
use HiEvents\Http\Actions\BoxOffice\PrintRelay\GetKioskPrintRelayStatusAction;
use HiEvents\Http\Actions\BoxOffice\PrintRelay\GetPendingKioskPrintJobsAction;
use HiEvents\Http\Actions\BoxOffice\ReprintBoxOfficeTicketAction;
use HiEvents\Http\Actions\BoxOffice\GetBoxOfficeOrderAction;
use HiEvents\Http\Actions\BoxOffice\GetBoxOfficeOrdersAction;
use HiEvents\Http\Actions\BoxOffice\SearchBoxOfficeAttendeesAction;
use HiEvents\Http\Actions\CapacityAssignments\CreateCapacityAssignmentAction;
use HiEvents\Http\Actions\CapacityAssignments\DeleteCapacityAssignmentAction;
use HiEvents\Http\Actions\CapacityAssignments\GetCapacityAssignmentAction;
use HiEvents\Http\Actions\CapacityAssignments\GetCapacityAssignmentsAction;
use HiEvents\Http\Actions\CapacityAssignments\UpdateCapacityAssignmentAction;
use HiEvents\Http\Actions\CheckInLists\CreateCheckInListAction;
use HiEvents\Http\Actions\CheckInLists\DeleteCheckInListAction;
use HiEvents\Http\Actions\CheckInLists\GetCheckInListAction;
use HiEvents\Http\Actions\CheckInLists\GetCheckInListsAction;
use HiEvents\Http\Actions\CheckInLists\Public\CreateAttendeeCheckInPublicAction;
use HiEvents\Http\Actions\CheckInLists\Public\DeleteAttendeeCheckInPublicAction;
use HiEvents\Http\Actions\CheckInLists\Public\GetCheckInListAttendeePublicAction;
use HiEvents\Http\Actions\CheckInLists\Public\GetCheckInListAttendeesPublicAction;
use HiEvents\Http\Actions\CheckInLists\Public\GetCheckInListPublicAction;
use HiEvents\Http\Actions\CheckInLists\Public\GetCheckInListStatsPublicAction;
use HiEvents\Http\Actions\CheckInLists\UpdateCheckInListAction;
use HiEvents\Http\Actions\Common\GetColorThemesAction;
use HiEvents\Http\Actions\Common\Webhooks\StripeIncomingWebhookAction;
use HiEvents\Http\Actions\Events\CreateEventAction;
use HiEvents\Http\Actions\EventAssistant\CreateEventFromAssistantAction;
use HiEvents\Http\Actions\EventAssistant\GetEventAssistantStatusAction;
use HiEvents\Http\Actions\EventAssistant\ImproveEventDescriptionAction;
use HiEvents\Http\Actions\EventAssistant\ReadEventPosterAction;
use HiEvents\Http\Actions\EventAssistant\ResearchEventDescriptionAction;
use HiEvents\Http\Actions\Events\DuplicateEventAction;
use HiEvents\Http\Actions\Events\GetEventAction;
use HiEvents\Http\Actions\Events\GetEventPublicAction;
use HiEvents\Http\Actions\Events\GetRecentEventPurchasesActionPublic;
use HiEvents\Http\Actions\Events\Pages\GetEventPagesAction;
use HiEvents\Http\Actions\Events\Pages\GetEventPagesPublicAction;
use HiEvents\Http\Actions\Events\Pages\UpdateEventPagesAction;
use HiEvents\Http\Actions\Events\GetEventsAction;
use HiEvents\Http\Actions\Events\GetOrganizerEventsPublicAction;
use HiEvents\Http\Actions\Organizers\CoverVideo\UploadOrganizerCoverVideoAction;
use HiEvents\Http\Actions\Organizers\Font\DeleteOrganizerFontAction;
use HiEvents\Http\Actions\Organizers\Font\GetOrganizerFontsAction;
use HiEvents\Http\Actions\Organizers\Font\UpdateOrganizerFontFamilyAction;
use HiEvents\Http\Actions\Organizers\Font\UploadOrganizerFontAction;
use HiEvents\Http\Actions\Questions\Files\DownloadQuestionAnswerFileAction;
use HiEvents\Http\Actions\Questions\Public\UploadQuestionAnswerFilePublicAction;
use HiEvents\Services\Domain\Question\File\QuestionAnswerFileUrlGenerator;
use HiEvents\Http\Actions\OrganizerCalendars\ConsultOrganizerCalendarActionPublic;
use HiEvents\Http\Actions\OrganizerCalendars\DownloadOrganizerCalendarMediaActionPublic;
use HiEvents\Http\Actions\OrganizerCalendars\GetOrganizerCalendarActionPublic;
use HiEvents\Http\Actions\OrganizerCalendars\GetOrganizerCalendarPageActionPublic;
use HiEvents\Http\Actions\OrganizerCalendars\RequestOrganizerCalendarCodeActionPublic;
use HiEvents\Http\Actions\OrganizerCalendars\VerifyOrganizerCalendarCodeActionPublic;
use HiEvents\Services\Domain\OrganizerCalendar\OrganizerCalendarMediaUrlGenerator;
use HiEvents\Services\Domain\OrganizerCalendar\OrganizerCalendarResolver;
use HiEvents\Http\Actions\Events\CoverVideo\UploadEventCoverVideoAction;
use HiEvents\Http\Actions\Events\Images\CreateEventImageAction;
use HiEvents\Http\Actions\Events\Images\DeleteEventImageAction;
use HiEvents\Http\Actions\Events\Images\GetEventImagesAction;
use HiEvents\Http\Actions\Events\Stats\GetEventStatsAction;
use HiEvents\Http\Actions\Events\UpdateEventAction;
use HiEvents\Http\Actions\Events\DeleteEventAction;
use HiEvents\Http\Actions\Events\GetEventDeletionStatusAction;
use HiEvents\Http\Actions\Events\UpdateEventStatusAction;
use HiEvents\Http\Actions\EventSettings\EditEventSettingsAction;
use HiEvents\Http\Actions\EventSettings\GetEventSettingsAction;
use HiEvents\Http\Actions\EventSettings\GetPlatformFeePreviewAction;
use HiEvents\Http\Actions\EmailTemplates\CreateOrganizerEmailTemplateAction;
use HiEvents\Http\Actions\EmailTemplates\CreateEventEmailTemplateAction;
use HiEvents\Http\Actions\EmailTemplates\UpdateOrganizerEmailTemplateAction;
use HiEvents\Http\Actions\EmailTemplates\UpdateEventEmailTemplateAction;
use HiEvents\Http\Actions\EmailTemplates\GetOrganizerEmailTemplatesAction;
use HiEvents\Http\Actions\EmailTemplates\GetEventEmailTemplatesAction;
use HiEvents\Http\Actions\EmailTemplates\DeleteOrganizerEmailTemplateAction;
use HiEvents\Http\Actions\EmailTemplates\DeleteEventEmailTemplateAction;
use HiEvents\Http\Actions\EmailTemplates\PreviewOrganizerEmailTemplateAction;
use HiEvents\Http\Actions\EmailTemplates\PreviewEventEmailTemplateAction;
use HiEvents\Http\Actions\EmailTemplates\GetAvailableTokensAction;
use HiEvents\Http\Actions\EmailTemplates\GetDefaultEmailTemplateAction;
use HiEvents\Http\Actions\EventSettings\PartialEditEventSettingsAction;
use HiEvents\Http\Actions\Images\CreateImageAction;
use HiEvents\Http\Actions\Images\DeleteImageAction;
use HiEvents\Http\Actions\Messages\CancelMessageAction;
use HiEvents\Http\Actions\Messages\GetMessageRecipientsAction;
use HiEvents\Http\Actions\Messages\GetMessagesAction;
use HiEvents\Http\Actions\Messages\SendMessageAction;
use HiEvents\Http\Actions\Orders\CancelOrderAction;
use HiEvents\Http\Actions\Orders\DownloadOrderInvoiceAction;
use HiEvents\Http\Actions\Orders\EditOrderAction;
use HiEvents\Http\Actions\Orders\ExportOrdersAction;
use HiEvents\Http\Actions\Orders\GetOrderAction;
use HiEvents\Http\Actions\Orders\GetOrdersAction;
use HiEvents\Http\Actions\Orders\MarkOrderAsPaidAction;
use HiEvents\Http\Actions\Orders\MessageOrderAction;
use HiEvents\Http\Actions\Orders\Payment\RefundOrderAction;
use HiEvents\Http\Actions\Orders\Payment\Stripe\CreatePaymentIntentActionPublic;
use HiEvents\Http\Actions\Orders\Payment\Stripe\GetPaymentIntentActionPublic;
use HiEvents\Http\Actions\Orders\Public\AbandonOrderActionPublic;
use HiEvents\Http\Actions\Orders\Public\GetOrderRefundProtectionActionPublic;
use HiEvents\Http\Actions\Orders\Public\UpdateOrderRefundProtectionActionPublic;
use HiEvents\Http\Actions\Orders\Public\CheckExistingOrderActionPublic;
use HiEvents\Http\Actions\Orders\Public\CompleteOrderActionPublic;
use HiEvents\Http\Actions\Orders\Public\CreateOrderActionPublic;
use HiEvents\Http\Actions\Orders\Public\DownloadOrderInvoicePublicAction;
use HiEvents\Http\Actions\Orders\Public\GetOrderActionPublic;
use HiEvents\Http\Actions\Orders\Public\TransitionOrderToOfflinePaymentPublicAction;
use HiEvents\Http\Actions\Orders\ResendOrderConfirmationAction;
use HiEvents\Http\Actions\Organizers\CreateOrganizerAction;
use HiEvents\Http\Actions\SelfService\EditAttendeePublicAction;
use HiEvents\Http\Actions\SelfService\EditOrderPublicAction;
use HiEvents\Http\Actions\SelfService\ResendAttendeeTicketPublicAction;
use HiEvents\Http\Actions\SelfService\ResendOrderConfirmationPublicAction;
use HiEvents\Http\Actions\Organizers\EditOrganizerAction;
use HiEvents\Http\Actions\Organizers\GetOrganizerAction;
use HiEvents\Http\Actions\Organizers\GetOrganizerEventsAction;
use HiEvents\Http\Actions\Organizers\GetOrganizersAction;
use HiEvents\Http\Actions\Organizers\GetPublicOrganizerAction;
use HiEvents\Http\Actions\Organizers\GetOrganizerByCustomDomainPublicAction;
use HiEvents\Http\Actions\Organizers\Contacts\CreateContactAction;
use HiEvents\Http\Actions\Organizers\Contacts\UploadContactImportAction;
use HiEvents\Http\Actions\Organizers\Contacts\RunContactImportAction;
use HiEvents\Http\Actions\Organizers\Contacts\RevertContactImportAction;
use HiEvents\Http\Actions\Organizers\Contacts\GetContactsAction;
use HiEvents\Http\Actions\Organizers\Contacts\GetContactsSummaryAction;
use HiEvents\Http\Actions\Organizers\Contacts\ExportContactsAction;
use HiEvents\Http\Actions\Organizers\Contacts\GetContactTagsAction;
use HiEvents\Http\Actions\Organizers\Contacts\AssignContactTagAction;
use HiEvents\Http\Actions\Organizers\Contacts\GetContactAction;
use HiEvents\Http\Actions\Organizers\Contacts\UpdateContactAction;
use HiEvents\Http\Actions\Organizers\Contacts\GetContactTimelineAction;
use HiEvents\Http\Actions\Organizers\Contacts\GetContactNotesAction;
use HiEvents\Http\Actions\Organizers\Contacts\CreateContactNoteAction;
use HiEvents\Http\Actions\Organizers\Contacts\DeleteContactNoteAction;
use HiEvents\Http\Actions\Organizers\Contacts\RemoveContactTagAction;
use HiEvents\Http\Actions\Organizers\Orders\GetOrganizerOrdersAction;
use HiEvents\Http\Actions\Organizers\Public\SendOrganizerContactMessagePublicAction;
use HiEvents\Http\Actions\LiveChat\Approval\DecideRefundAction;
use HiEvents\Http\Actions\LiveChat\Approval\DecideRefundPublicAction;
use HiEvents\Http\Actions\LiveChat\Approval\GetRefundApprovalAction;
use HiEvents\Http\Actions\LiveChat\Approval\GetRefundApprovalPublicAction;
use HiEvents\Http\Actions\LiveChat\GetOrganizerLiveChatAction;
use HiEvents\Http\Actions\LiveChat\GetOrganizerLiveChatsAction;
use HiEvents\Http\Actions\LiveChat\Public\ConfirmLiveChatRefundPublicAction;
use HiEvents\Http\Actions\LiveChat\Public\GetLiveChatConfigPublicAction;
use HiEvents\Http\Actions\LiveChat\Public\GetLiveChatMessagesPublicAction;
use HiEvents\Http\Actions\LiveChat\Public\PostLiveChatMessagePublicAction;
use HiEvents\Http\Actions\LiveChat\Public\RequestLiveChatRefundCodePublicAction;
use HiEvents\Http\Actions\LiveChat\Public\StartLiveChatPublicAction;
use HiEvents\Http\Actions\LiveChat\Public\SubmitLiveChatContactPublicAction;
use HiEvents\Http\Actions\LiveChat\Public\VerifyLiveChatRefundCodePublicAction;
use HiEvents\Http\Actions\Organizers\Public\SubscribeToOrganizerNewsletterPublicAction;
use HiEvents\Http\Actions\Organizers\Newsletter\DeleteOrganizerNewsletterSubscriberAction;
use HiEvents\Http\Actions\Organizers\Newsletter\ExportOrganizerNewsletterSubscribersAction;
use HiEvents\Http\Actions\Organizers\Newsletter\GetOrganizerNewsletterSubscribersAction;
use HiEvents\Http\Actions\DemoRequests\SendDemoRequestPublicAction;
use HiEvents\Http\Actions\CaseStudies\GetCaseStudyStatsAction;
use HiEvents\Http\Actions\Booth\GetBoothTicketContactsAction;
use HiEvents\Http\Actions\Booth\VerifyBoothTicketAction;
use HiEvents\Http\Actions\Organizers\Settings\GetOrganizerSettingsAction;
use HiEvents\Http\Actions\Organizers\Settings\PartialUpdateOrganizerSettingsAction;
use HiEvents\Http\Actions\Organizers\Stats\GetOrganizerPayoutsSummaryAction;
use HiEvents\Http\Actions\Organizers\Stats\GetOrganizerStatsAction;
use HiEvents\Http\Actions\Organizers\DeleteOrganizerAction;
use HiEvents\Http\Actions\Organizers\GetOrganizerDeletionStatusAction;
use HiEvents\Http\Actions\Organizers\UpdateOrganizerStatusAction;
use HiEvents\Http\Actions\Organizers\Webhooks\CreateOrganizerWebhookAction;
use HiEvents\Http\Actions\Organizers\Webhooks\DeleteOrganizerWebhookAction;
use HiEvents\Http\Actions\Organizers\Webhooks\EditOrganizerWebhookAction;
use HiEvents\Http\Actions\Organizers\Webhooks\GetOrganizerWebhookAction;
use HiEvents\Http\Actions\Organizers\Webhooks\GetOrganizerWebhookLogsAction;
use HiEvents\Http\Actions\Organizers\Webhooks\GetOrganizerWebhooksAction;
use HiEvents\Http\Actions\ProductCategories\CreateProductCategoryAction;
use HiEvents\Http\Actions\ProductCategories\DeleteProductCategoryAction;
use HiEvents\Http\Actions\ProductCategories\EditProductCategoryAction;
use HiEvents\Http\Actions\ProductCategories\GetProductCategoriesAction;
use HiEvents\Http\Actions\ProductCategories\GetProductCategoryAction;
use HiEvents\Http\Actions\Products\CreateProductAction;
use HiEvents\Http\Actions\Products\DeleteProductAction;
use HiEvents\Http\Actions\Products\EditProductAction;
use HiEvents\Http\Actions\Products\GetProductAction;
use HiEvents\Http\Actions\Products\GetProductsAction;
use HiEvents\Http\Actions\Products\SortProductsAction;
use HiEvents\Http\Actions\PromoCodes\CreatePromoCodeAction;
use HiEvents\Http\Actions\PromoCodes\DeletePromoCodeAction;
use HiEvents\Http\Actions\PromoCodes\GetPromoCodeAction;
use HiEvents\Http\Actions\PromoCodes\GetPromoCodePublic;
use HiEvents\Http\Actions\PromoCodes\GetPromoCodesAction;
use HiEvents\Http\Actions\PromoCodes\UpdatePromoCodeAction;
use HiEvents\Http\Actions\Questions\CreateQuestionAction;
use HiEvents\Http\Actions\Questions\DeleteQuestionAction;
use HiEvents\Http\Actions\Questions\EditQuestionAction;
use HiEvents\Http\Actions\Questions\EditQuestionAnswerAction;
use HiEvents\Http\Actions\Questions\ExportQuestionAnswersAction;
use HiEvents\Http\Actions\Questions\GetQuestionAction;
use HiEvents\Http\Actions\Questions\GetQuestionsAction;
use HiEvents\Http\Actions\Questions\GetQuestionAnswerDistributionAction;
use HiEvents\Http\Actions\Questions\GetQuestionsPublicAction;
use HiEvents\Http\Actions\Questions\SortQuestionsAction;
use HiEvents\Http\Actions\Reports\ExportOrganizerReportAction;
use HiEvents\Http\Actions\Reports\GetOrganizerReportAction;
use HiEvents\Http\Actions\Reports\GetReportAction;
use HiEvents\Http\Actions\Sitemap\GetSitemapEventsAction;
use HiEvents\Http\Actions\Sitemap\GetSitemapIndexAction;
use HiEvents\Http\Actions\Sitemap\GetSitemapOrganizersAction;
use HiEvents\Http\Actions\TaxesAndFees\CreateTaxOrFeeAction;
use HiEvents\Http\Actions\TaxesAndFees\DeleteTaxOrFeeAction;
use HiEvents\Http\Actions\TaxesAndFees\EditTaxOrFeeAction;
use HiEvents\Http\Actions\TaxesAndFees\GetTaxOrFeeAction;
use HiEvents\Http\Actions\Users\CancelEmailChangeAction;
use HiEvents\Http\Actions\Auth\ConfirmEmailAddressFromLinkAction;
use HiEvents\Http\Actions\Users\ConfirmEmailAddressAction;
use HiEvents\Http\Actions\Users\ConfirmEmailChangeAction;
use HiEvents\Http\Actions\Users\ConfirmEmailWithCodeAction;
use HiEvents\Http\Actions\Users\CreateUserAction;
use HiEvents\Http\Actions\Users\DeleteInvitationAction;
use HiEvents\Http\Actions\Users\GetMeAction;
use HiEvents\Http\Actions\Users\GetUserAction;
use HiEvents\Http\Actions\Users\GetUsersAction;
use HiEvents\Http\Actions\Users\ResendEmailConfirmationAction;
use HiEvents\Http\Actions\Users\ResendInvitationAction;
use HiEvents\Http\Actions\Users\UpdateMeAction;
use HiEvents\Http\Actions\Users\UpdateUserAction;
use HiEvents\Http\Actions\Admin\Accounts\AssignConfigurationAction;
use HiEvents\Http\Actions\Admin\Accounts\GetAccountAction as GetAdminAccountAction;
use HiEvents\Http\Actions\Admin\Accounts\GetAllAccountsAction as GetAllAdminAccountsAction;
use HiEvents\Http\Actions\Admin\Accounts\UpdateAccountVatSettingAction as UpdateAdminAccountVatSettingAction;
use HiEvents\Http\Actions\Admin\Configurations\CreateConfigurationAction;
use HiEvents\Http\Actions\Admin\Configurations\DeleteConfigurationAction;
use HiEvents\Http\Actions\Admin\Configurations\GetAllConfigurationsAction;
use HiEvents\Http\Actions\Admin\Configurations\UpdateConfigurationAction;
use HiEvents\Http\Actions\Admin\Events\GetAllEventsAction as GetAllAdminEventsAction;
use HiEvents\Http\Actions\Admin\Events\GetUpcomingEventsAction;
use HiEvents\Http\Actions\Admin\FailedJobs\DeleteAllFailedJobsAction;
use HiEvents\Http\Actions\Admin\FailedJobs\DeleteFailedJobAction;
use HiEvents\Http\Actions\Admin\FailedJobs\GetAllFailedJobsAction;
use HiEvents\Http\Actions\Admin\FailedJobs\RetryAllFailedJobsAction;
use HiEvents\Http\Actions\Admin\FailedJobs\RetryFailedJobAction;
use HiEvents\Http\Actions\Admin\Messages\ApproveMessageAction;
use HiEvents\Http\Actions\Admin\Messages\GetAllMessagesAction as GetAllAdminMessagesAction;
use HiEvents\Http\Actions\Admin\GetMessagingTiersAction;
use HiEvents\Http\Actions\Admin\Accounts\UpdateAccountMessagingTierAction;
use HiEvents\Http\Actions\Admin\Organizers\GetAccountOrganizersAction as GetAdminAccountOrganizersAction;
use HiEvents\Http\Actions\Admin\Organizers\UpdateOrganizerCustomDomainAction as UpdateAdminOrganizerCustomDomainAction;
use HiEvents\Http\Actions\Admin\Organizers\UpdateOrganizerHomepageTemplateAction as UpdateAdminOrganizerHomepageTemplateAction;
use HiEvents\Http\Actions\Admin\Organizers\UpdateOrganizerSiteContentAction as UpdateAdminOrganizerSiteContentAction;
use HiEvents\Http\Actions\Admin\Orders\GetAllOrdersAction;
use HiEvents\Http\Actions\Admin\Attribution\GetUtmAttributionStatsAction;
use HiEvents\Http\Actions\Admin\GetSystemInfoAction;
use HiEvents\Http\Actions\Admin\Stats\GetAdminDashboardDataAction;
use HiEvents\Http\Actions\Admin\Stats\GetAdminStatsAction;
use HiEvents\Http\Actions\Admin\Users\GetAllUsersAction;
use HiEvents\Http\Actions\Admin\Users\StartImpersonationAction;
use HiEvents\Http\Actions\Admin\Users\StopImpersonationAction;
use HiEvents\Http\Actions\TicketLookup\GetOrdersByLookupTokenAction;
use HiEvents\Http\Actions\TicketLookup\SendTicketLookupEmailAction;
use HiEvents\Http\Actions\Waitlist\Organizer\CancelWaitlistEntryAction;
use HiEvents\Http\Actions\Waitlist\Organizer\GetWaitlistEntriesAction;
use HiEvents\Http\Actions\Waitlist\Organizer\GetWaitlistStatsAction;
use HiEvents\Http\Actions\Waitlist\Organizer\OfferWaitlistEntryAction;
use HiEvents\Http\Actions\Waitlist\Public\CancelWaitlistEntryActionPublic;
use HiEvents\Http\Actions\Waitlist\Public\CreateWaitlistEntryActionPublic;
use HiEvents\Http\Actions\Webhooks\CreateWebhookAction;
use HiEvents\Http\Actions\Webhooks\DeleteWebhookAction;
use HiEvents\Http\Actions\Webhooks\EditWebhookAction;
use HiEvents\Http\Actions\Webhooks\GetWebhookAction;
use HiEvents\Http\Actions\Webhooks\GetWebhookLogsAction;
use HiEvents\Http\Actions\Webhooks\GetWebhooksAction;
use Illuminate\Routing\Router;

/** @var Router|Router $router */
$router = app()->get('router');

$router->prefix('/auth')->group(
    function (Router $router): void {
        // Auth
        $router->post('/login', LoginAction::class)->name('auth.login');
        $router->post('/logout', LogoutAction::class)->name('auth.logout');
        $router->post('/register', CreateAccountAction::class)->name('auth.register');
        $router->post('/forgot-password', ForgotPasswordAction::class)->name('auth.forgot-password');
        $router->post('/confirm-email/{token}', ConfirmEmailAddressFromLinkAction::class)
            ->middleware('throttle:10,1')
            ->name('auth.confirm-email');

        // Invitations
        $router->get('/invitation/{invite_token}', GetUserInvitationAction::class)->name('auth.invitation');
        $router->post('/invitation/{invite_token}', AcceptInvitationAction::class)->name('auth.accept-invitation');

        // Reset Passwords
        $router->get('/reset-password/{reset_token}', ValidateResetPasswordTokenAction::class)->name('auth.validate-reset-password-token');
        $router->post('/reset-password/{reset_token}', ResetPasswordAction::class)->name('auth.reset-password');
    }
);

/**
 * Logged In Routes
 */
$router->middleware(['auth:api'])->group(
    function (Router $router): void {
        // Auth
        $router->get('/auth/logout', LogoutAction::class);
        $router->post('/auth/refresh', RefreshTokenAction::class);

        // Users
        $router->get('/users/me', GetMeAction::class);
        $router->put('/users/me', UpdateMeAction::class);
        $router->post('/users', CreateUserAction::class);
        $router->get('/users', GetUsersAction::class);
        $router->get('/users/{user_id}', GetUserAction::class);
        $router->put('/users/{user_id}', UpdateUserAction::class);
        $router->post('/users/{user_id}/email-change/{changeToken}', ConfirmEmailChangeAction::class);
        $router->post('/users/{user_id}/invitation', ResendInvitationAction::class);
        $router->delete('/users/{user_id}/invitation', DeleteInvitationAction::class);
        $router->delete('/users/{user_id}/email-change', CancelEmailChangeAction::class);
        $router->post('/users/{user_id}/confirm-email/{resetToken}', ConfirmEmailAddressAction::class);
        $router->post('/users/{user_id}/resend-email-confirmation', ResendEmailConfirmationAction::class);
        $router->post('/users/{user_id}/confirm-email-with-code', ConfirmEmailWithCodeAction::class);

        // Accounts
        $router->get('/accounts/{account_id?}', GetAccountAction::class);
        $router->put('/accounts/{account_id?}', UpdateAccountAction::class);
        $router->get('/accounts/{account_id}/stripe/connect_accounts', GetStripeConnectAccountsAction::class);
        $router->post('/accounts/{account_id}/stripe/connect', CreateStripeConnectAccountAction::class);

        // VAT Settings
        $router->get('/accounts/{account_id}/vat-settings', GetAccountVatSettingAction::class);
        $router->post('/accounts/{account_id}/vat-settings', UpsertAccountVatSettingAction::class);

        // Organizers
        $router->post('/organizers', CreateOrganizerAction::class);
        // This is POST instead of PUT because you can't upload files via PUT in PHP (at least not easily)
        $router->post('/organizers/{organizer_id}', EditOrganizerAction::class);
        $router->post('/organizers/{organizer_id}/cover-video', UploadOrganizerCoverVideoAction::class);
        $router->get('/organizers/{organizer_id}/fonts', GetOrganizerFontsAction::class);
        $router->post('/organizers/{organizer_id}/fonts', UploadOrganizerFontAction::class);
        $router->put('/organizers/{organizer_id}/fonts/family', UpdateOrganizerFontFamilyAction::class);
        $router->delete('/organizers/{organizer_id}/fonts/{font_id}', DeleteOrganizerFontAction::class);
        $router->put('/organizers/{organizer_id}/status', UpdateOrganizerStatusAction::class);
        $router->delete('/organizers/{organizer_id}', DeleteOrganizerAction::class);
        $router->get('/organizers/{organizer_id}/deletion-status', GetOrganizerDeletionStatusAction::class);
        $router->get('/organizers', GetOrganizersAction::class);
        $router->get('/organizers/{organizer_id}', GetOrganizerAction::class);
        $router->get('/organizers/{organizer_id}/events', GetOrganizerEventsAction::class);
        $router->get('/organizers/{organizer_id}/stats', GetOrganizerStatsAction::class);
        $router->get('/organizers/{organizer_id}/payouts-summary', GetOrganizerPayoutsSummaryAction::class);
        $router->get('/organizers/{organizer_id}/orders', GetOrganizerOrdersAction::class);
        $router->get('/organizers/{organizer_id}/contacts', GetContactsAction::class);
        $router->get('/organizers/{organizer_id}/contacts/summary', GetContactsSummaryAction::class);
        $router->get('/organizers/{organizer_id}/contacts/export', ExportContactsAction::class);
        $router->get('/organizers/{organizer_id}/contacts/tags', GetContactTagsAction::class);
        $router->post('/organizers/{organizer_id}/contacts/tags', AssignContactTagAction::class);
        $router->post('/organizers/{organizer_id}/contacts', CreateContactAction::class);
        $router->post('/organizers/{organizer_id}/contacts/imports/upload', UploadContactImportAction::class);
        $router->post('/organizers/{organizer_id}/contacts/imports', RunContactImportAction::class);
        $router->delete('/organizers/{organizer_id}/contacts/imports/{import_id}', RevertContactImportAction::class);
        $router->get('/organizers/{organizer_id}/contacts/{contact_id}', GetContactAction::class);
        $router->put('/organizers/{organizer_id}/contacts/{contact_id}', UpdateContactAction::class);
        $router->get('/organizers/{organizer_id}/contacts/{contact_id}/timeline', GetContactTimelineAction::class);
        $router->get('/organizers/{organizer_id}/contacts/{contact_id}/notes', GetContactNotesAction::class);
        $router->post('/organizers/{organizer_id}/contacts/{contact_id}/notes', CreateContactNoteAction::class);
        $router->delete('/organizers/{organizer_id}/contacts/{contact_id}/notes/{note_id}', DeleteContactNoteAction::class);
        $router->delete('/organizers/{organizer_id}/contacts/{contact_id}/tags/{tag_id}', RemoveContactTagAction::class);
        $router->get('/organizers/{organizer_id}/settings', GetOrganizerSettingsAction::class);
        $router->patch('/organizers/{organizer_id}/settings', PartialUpdateOrganizerSettingsAction::class);
        $router->post('/organizers/{organizer_id}/settings/meta-conversions-api/test', TestMetaConversionsApiAction::class)
            ->middleware('throttle:10,1');
        $router->get('/organizers/{organizer_id}/sms/settings', GetOrganizerSmsSettingsAction::class);
        $router->put('/organizers/{organizer_id}/sms/settings', UpdateOrganizerSmsSettingsAction::class);
        $router->post('/organizers/{organizer_id}/sms/settings/regenerate-signing-key', RegenerateSmsWebhookSigningKeyAction::class);
        $router->post('/organizers/{organizer_id}/sms/settings/test', TestSmsConnectionAction::class)
            ->middleware('throttle:10,1');
        $router->post('/organizers/{organizer_id}/sms/settings/import-history', StartSmsHistoryImportAction::class)
            ->middleware('throttle:5,1');
        $router->get('/organizers/{organizer_id}/sms/reply-templates', GetSmsReplyTemplatesAction::class);
        $router->post('/organizers/{organizer_id}/sms/reply-templates', CreateSmsReplyTemplateAction::class);
        $router->put('/organizers/{organizer_id}/sms/reply-templates/{template_id}', UpdateSmsReplyTemplateAction::class)
            ->where('template_id', '[0-9]+');
        $router->delete('/organizers/{organizer_id}/sms/reply-templates/{template_id}', DeleteSmsReplyTemplateAction::class)
            ->where('template_id', '[0-9]+');
        $router->get('/organizers/{organizer_id}/sms/keywords', GetSmsLineKeywordsAction::class);
        $router->post('/organizers/{organizer_id}/sms/keywords', CreateSmsLineKeywordAction::class);
        $router->put('/organizers/{organizer_id}/sms/keywords/{keyword_id}', UpdateSmsLineKeywordAction::class)
            ->where('keyword_id', '[0-9]+');
        $router->delete('/organizers/{organizer_id}/sms/keywords/{keyword_id}', DeleteSmsLineKeywordAction::class)
            ->where('keyword_id', '[0-9]+');
        $router->get('/organizers/{organizer_id}/sms/opt-outs', GetSmsOptOutsAction::class);
        $router->post('/organizers/{organizer_id}/sms/opt-outs', AddSmsOptOutAction::class);
        $router->delete('/organizers/{organizer_id}/sms/opt-outs/{opt_out_id}', RemoveSmsOptOutAction::class)
            ->where('opt_out_id', '[0-9]+');
        $router->get('/organizers/{organizer_id}/sms/subscriptions', GetSmsSubscriptionsAction::class);
        $router->get('/organizers/{organizer_id}/sms/subscriptions/export', ExportSmsSubscriptionsAction::class)
            ->middleware('throttle:10,1');
        $router->get('/organizers/{organizer_id}/sms/team-contacts',GetOrganizerTeamContactsAction::class);
        $router->post('/organizers/{organizer_id}/sms/team-contacts', SaveOrganizerTeamContactAction::class)
            ->middleware('throttle:30,1');
        $router->delete('/organizers/{organizer_id}/sms/team-contacts/{contact_id}', DeleteOrganizerTeamContactAction::class)
            ->where('contact_id', '[0-9]+');
        $router->get('/organizers/{organizer_id}/sms/conversations', GetSmsConversationsAction::class);
        $router->get('/organizers/{organizer_id}/sms/unread-count', GetSmsUnreadCountAction::class);
        $router->get('/organizers/{organizer_id}/sms/campaigns', GetSmsCampaignsAction::class);
        $router->get('/organizers/{organizer_id}/sms/campaigns/{campaign_id}/recipients', GetSmsCampaignRecipientsAction::class)
            ->where('campaign_id', '[0-9]+');
        $router->get('/organizers/{organizer_id}/sms/reminders', GetSmsRemindersAction::class);
        $router->post('/organizers/{organizer_id}/sms/reminders', ScheduleSmsReminderAction::class)
            ->middleware('throttle:20,1');
        $router->post('/organizers/{organizer_id}/sms/reminders/preview', PreviewSmsReminderAction::class)
            ->middleware('throttle:60,1');
        $router->post('/organizers/{organizer_id}/sms/reminders/{reminder_id}/cancel', CancelSmsReminderAction::class)
            ->where('reminder_id', '[0-9]+');
        $router->put('/organizers/{organizer_id}/sms/reminders/{reminder_id}', UpdateSmsReminderAction::class)
            ->where('reminder_id', '[0-9]+')
            ->middleware('throttle:20,1');
        $router->get('/organizers/{organizer_id}/sms/conversations/{conversation_id}', GetSmsConversationAction::class)
            ->where('conversation_id', '[0-9]+');
        $router->patch('/organizers/{organizer_id}/sms/conversations/{conversation_id}', UpdateSmsConversationAction::class)
            ->where('conversation_id', '[0-9]+');
        $router->post('/organizers/{organizer_id}/sms/conversations/{conversation_id}/messages', SendSmsReplyAction::class)
            ->where('conversation_id', '[0-9]+')
            ->middleware('throttle:30,1');
        $router->post('/organizers/{organizer_id}/sms/conversations/{conversation_id}/draft', RegenerateSmsDraftAction::class)
            ->where('conversation_id', '[0-9]+')
            ->middleware('throttle:20,1');
        $router->post('/organizers/{organizer_id}/sms/assistant/preview', PreviewSmsAssistantAction::class)
            ->middleware('throttle:10,1');
        $router->get('/organizers/{organizer_id}/refund-approvals/{request_id}', GetRefundApprovalAction::class)
            ->where('request_id', '[0-9]+');
        $router->post('/organizers/{organizer_id}/refund-approvals/{request_id}/decision', DecideRefundAction::class)
            ->where('request_id', '[0-9]+')
            ->middleware('throttle:20,1');
        $router->get('/organizers/{organizer_id}/live-chats', GetOrganizerLiveChatsAction::class);
        $router->get('/organizers/{organizer_id}/live-chats/{live_chat_id}', GetOrganizerLiveChatAction::class)
            ->where('live_chat_id', '[0-9]+');
        $router->get('/organizers/{organizer_id}/newsletter-subscribers', GetOrganizerNewsletterSubscribersAction::class);
        $router->post('/organizers/{organizer_id}/newsletter-subscribers/export', ExportOrganizerNewsletterSubscribersAction::class)
            ->middleware('throttle:10,1');
        $router->delete('/organizers/{organizer_id}/newsletter-subscribers/{subscriber_id}', DeleteOrganizerNewsletterSubscriberAction::class)
            ->where('subscriber_id', '[0-9]+');
        $router->get('/organizers/{organizer_id}/qr-campaigns', GetQrCampaignsAction::class);
        $router->post('/organizers/{organizer_id}/qr-campaigns', CreateQrCampaignAction::class);
        $router->put('/organizers/{organizer_id}/qr-campaigns/{qr_campaign_id}', UpdateQrCampaignAction::class);
        $router->delete('/organizers/{organizer_id}/qr-campaigns/{qr_campaign_id}', DeleteQrCampaignAction::class);

        // Loyalty cards (Apple Wallet / Google Wallet)
        $router->get('/organizers/{organizer_id}/loyalty-program', GetLoyaltyProgramAction::class);
        $router->get('/organizers/{organizer_id}/contacts/{contact_id}/loyalty-card', GetContactLoyaltyCardAction::class);
        $router->put('/organizers/{organizer_id}/loyalty-program', UpsertLoyaltyProgramAction::class);
        $router->post('/organizers/{organizer_id}/loyalty-cards/stamp', StampLoyaltyCardAction::class)
            ->middleware('throttle:120,1');
        $router->get('/organizers/{organizer_id}/qr-links', GetQrLinksAction::class);
        $router->post('/organizers/{organizer_id}/qr-links', CreateQrLinkAction::class);
        $router->put('/organizers/{organizer_id}/qr-links/{qr_link_id}', UpdateQrLinkAction::class);
        $router->delete('/organizers/{organizer_id}/qr-links/{qr_link_id}', DeleteQrLinkAction::class);
        $router->get('/organizers/{organizer_id}/qr-links/{qr_link_id}/stats', GetQrLinkStatsAction::class);
        $router->get('/organizers/{organizer_id}/qr-links/{qr_link_id}/poster', GetQrLinkPosterAction::class)
            ->middleware('throttle:30,1');
        $router->get('/organizers/{organizer_id}/social/connection', GetSocialConnectionAction::class);
        $router->delete('/organizers/{organizer_id}/social/connection', DisconnectSocialConnectionAction::class);
        $router->post('/organizers/{organizer_id}/social/connection', ConnectMetaPageAction::class)
            ->middleware('throttle:10,1');
        $router->post('/organizers/{organizer_id}/social/meta/login-url', GetMetaLoginUrlAction::class)
            ->middleware('throttle:10,1');
        $router->get('/organizers/{organizer_id}/social/meta/pending-pages/{selection_key}', GetPendingMetaPagesAction::class)
            ->where('selection_key', '[A-Za-z0-9]{20,100}');
        $router->get('/organizers/{organizer_id}/social/posts', GetSocialPostsAction::class);
        $router->post('/organizers/{organizer_id}/social/posts', CreateSocialPostsAction::class)
            ->middleware('throttle:30,1');
        $router->put('/organizers/{organizer_id}/social/posts/{post_id}', UpdateSocialPostAction::class)
            ->where('post_id', '[0-9]+');
        $router->delete('/organizers/{organizer_id}/social/posts/{post_id}', DeleteSocialPostAction::class)
            ->where('post_id', '[0-9]+');
        $router->post('/organizers/{organizer_id}/social/posts/{post_id}/schedule', ScheduleSocialPostAction::class)
            ->where('post_id', '[0-9]+');
        $router->post('/organizers/{organizer_id}/social/posts/{post_id}/cancel', CancelSocialPostAction::class)
            ->where('post_id', '[0-9]+');
        $router->post('/organizers/{organizer_id}/social/posts/{post_id}/request-changes', RequestSocialPostChangesAction::class)
            ->where('post_id', '[0-9]+')
            ->middleware('throttle:30,1');
        $router->post('/organizers/{organizer_id}/social/media/uploads', StartSocialMediaUploadAction::class)
            ->middleware('throttle:60,1');
        $router->post('/organizers/{organizer_id}/social/media/uploads/{file_id}/chunks', AppendSocialMediaChunkAction::class)
            ->where('file_id', '[0-9]+')
            ->middleware('throttle:300,1');
        $router->post('/organizers/{organizer_id}/social/media/uploads/{file_id}/complete', CompleteSocialMediaUploadAction::class)
            ->where('file_id', '[0-9]+')
            ->middleware('throttle:60,1');
        $router->get('/organizers/{organizer_id}/social/media/{file_id}/content', GetSocialMediaContentAction::class)
            ->where('file_id', '[0-9]+');
        $router->get('/organizers/{organizer_id}/social/feed', GetSocialFeedAction::class);
        $router->get('/organizers/{organizer_id}/social/stories', GetSocialStoriesAction::class);
        $router->get('/organizers/{organizer_id}/social/feed-items/{feed_item_id}/comments', GetSocialCommentsAction::class)
            ->where('feed_item_id', '[0-9]+');
        $router->post('/organizers/{organizer_id}/social/comments/{comment_id}/suggest-reply', SuggestSocialCommentReplyAction::class)
            ->where('comment_id', '[0-9]+')
            ->middleware('throttle:20,1');
        $router->post('/organizers/{organizer_id}/social/comments/{comment_id}/reply', ReplyToSocialCommentAction::class)
            ->where('comment_id', '[0-9]+')
            ->middleware('throttle:30,1');
        $router->get('/organizers/{organizer_id}/reports/{report_type}', GetOrganizerReportAction::class);
        $router->get('/organizers/{organizer_id}/reports/{report_type}/export', ExportOrganizerReportAction::class);
        $router->post('/organizers/{organizer_id}/webhooks', CreateOrganizerWebhookAction::class);
        $router->get('/organizers/{organizer_id}/webhooks', GetOrganizerWebhooksAction::class);
        $router->put('/organizers/{organizer_id}/webhooks/{webhook_id}', EditOrganizerWebhookAction::class);
        $router->get('/organizers/{organizer_id}/webhooks/{webhook_id}', GetOrganizerWebhookAction::class);
        $router->delete('/organizers/{organizer_id}/webhooks/{webhook_id}', DeleteOrganizerWebhookAction::class);
        $router->get('/organizers/{organizer_id}/webhooks/{webhook_id}/logs', GetOrganizerWebhookLogsAction::class);

        // Email Templates - Organizer level
        $router->get('/organizers/{organizerId}/email-templates', GetOrganizerEmailTemplatesAction::class);
        $router->get('/email-templates/defaults', GetDefaultEmailTemplateAction::class);
        $router->post('/organizers/{organizerId}/email-templates', CreateOrganizerEmailTemplateAction::class);
        $router->put('/organizers/{organizerId}/email-templates/{templateId}', UpdateOrganizerEmailTemplateAction::class);
        $router->delete('/organizers/{organizerId}/email-templates/{templateId}', DeleteOrganizerEmailTemplateAction::class);
        $router->post('/organizers/{organizerId}/email-templates/preview', PreviewOrganizerEmailTemplateAction::class);
        $router->get('/email-templates/tokens/{templateType}', GetAvailableTokensAction::class);

        // Taxes and Fees
        $router->post('/accounts/{account_id}/taxes-and-fees', CreateTaxOrFeeAction::class);
        $router->get('/accounts/{account_id}/taxes-and-fees', GetTaxOrFeeAction::class);
        $router->put('/accounts/{account_id}/taxes-and-fees/{tax_or_fee_id}', EditTaxOrFeeAction::class);
        $router->delete('/accounts/{account_id}/taxes-and-fees/{tax_or_fee_id}', DeleteTaxOrFeeAction::class);

        // Events
        // Event creation assistant
        $router->get('/events/assistant', GetEventAssistantStatusAction::class);
        $router->post('/events/assistant/poster', ReadEventPosterAction::class)->middleware('throttle:20,1');
        $router->post('/events/assistant/description', ImproveEventDescriptionAction::class)->middleware('throttle:20,1');
        $router->post('/events/assistant/description/research', ResearchEventDescriptionAction::class)->middleware('throttle:20,1');
        $router->post('/events/assistant/create', CreateEventFromAssistantAction::class);
        $router->post('/events', CreateEventAction::class);
        $router->get('/events', GetEventsAction::class);
        $router->get('/events/{event_id}', GetEventAction::class);
        $router->put('/events/{event_id}', UpdateEventAction::class);
        $router->put('/events/{event_id}/status', UpdateEventStatusAction::class);
        $router->delete('/events/{event_id}', DeleteEventAction::class);
        $router->get('/events/{event_id}/deletion-status', GetEventDeletionStatusAction::class);
        $router->post('/events/{event_id}/duplicate', DuplicateEventAction::class);

        // Product Categories
        $router->post('/events/{event_id}/product-categories', CreateProductCategoryAction::class);
        $router->get('/events/{event_id}/product-categories', GetProductCategoriesAction::class);
        $router->get('/events/{event_id}/product-categories/{category_id}', GetProductCategoryAction::class);
        $router->put('/events/{event_id}/product-categories/{category_id}', EditProductCategoryAction::class);
        $router->delete('/events/{event_id}/product-categories/{category_id}', DeleteProductCategoryAction::class);

        // Products
        $router->post('/events/{event_id}/products', CreateProductAction::class);
        $router->post('/events/{event_id}/products/sort', SortProductsAction::class);
        $router->put('/events/{event_id}/products/{ticket_id}', EditProductAction::class);
        $router->get('/events/{event_id}/products/{ticket_id}', GetProductAction::class);
        $router->delete('/events/{event_id}/products/{ticket_id}', DeleteProductAction::class);
        $router->get('/events/{event_id}/products', GetProductsAction::class);

        // Stats
        $router->get('/events/{event_id}/stats', GetEventStatsAction::class);
        $router->get('/events/{event_id}/stats/question-answers', GetQuestionAnswerDistributionAction::class);

        // Email Templates - Event level
        $router->get('/events/{eventId}/email-templates', GetEventEmailTemplatesAction::class);
        $router->post('/events/{eventId}/email-templates', CreateEventEmailTemplateAction::class);
        $router->put('/events/{eventId}/email-templates/{templateId}', UpdateEventEmailTemplateAction::class);
        $router->delete('/events/{eventId}/email-templates/{templateId}', DeleteEventEmailTemplateAction::class);
        $router->post('/events/{eventId}/email-templates/preview', PreviewEventEmailTemplateAction::class);

        // Attendees
        $router->post('/events/{event_id}/attendees', CreateAttendeeAction::class);
        $router->get('/events/{event_id}/attendees', GetAttendeesAction::class);
        $router->get('/events/{event_id}/attendees/{attendee_id}', GetAttendeeAction::class);
        $router->put('/events/{event_id}/attendees/{attendee_id}', EditAttendeeAction::class);
        $router->patch('/events/{event_id}/attendees/{attendee_id}', PartialEditAttendeeAction::class);
        $router->post('/events/{event_id}/attendees/export', ExportAttendeesAction::class);
        $router->post('/events/{event_id}/attendees/export-entry-control', ExportAttendeeEntryControlListAction::class);
        $router->post('/events/{event_id}/attendees/{attendee_public_id}/resend-ticket', ResendAttendeeTicketAction::class);
        $router->post('/events/{event_id}/attendees/{attendee_public_id}/check_in', CheckInAttendeeAction::class);

        // Box Office (PICHA Kiosk, slice 1)
        $router->post('/events/{event_id}/box-office-sales', CreateBoxOfficeSaleAction::class);
        $router->get('/events/{event_id}/box-office-sales', GetBoxOfficeSalesAction::class);
        $router->get('/events/{event_id}/box-office-stats', GetBoxOfficeStatsAction::class);
        $router->get('/events/{event_id}/attendees/{attendee_public_id}/ticket.pdf', GetBoxOfficeTicketPdfAction::class);
        $router->get('/events/{event_id}/ticket-preview.png', GetEventTicketPreviewImageAction::class);
        $router->post('/events/{event_id}/attendees/{attendee_public_id}/reprint', ReprintBoxOfficeTicketAction::class);
        $router->post('/events/{event_id}/attendees/{attendee_public_id}/print-zpl', PrintBoxOfficeZplAction::class);
        $router->post('/events/{event_id}/attendees/{attendee_public_id}/zpl', GetBoxOfficeTicketZplAction::class);

        // Box Office (PICHA Kiosk v2 — operator account, D23)
        $router->get('/box-office/context', GetBoxOfficeContextAction::class);
        $router->get('/viewer/events', GetViewerEventsAction::class);
        $router->get('/events/{event_id}/box-office/products', GetBoxOfficeProductsAction::class);
        $router->get('/events/{event_id}/box-office/attendees', SearchBoxOfficeAttendeesAction::class);
        $router->post('/events/{event_id}/box-office/attendees/{attendee_public_id}/check-in', CheckInBoxOfficeAttendeeAction::class);
        $router->get('/events/{event_id}/box-office/orders', GetBoxOfficeOrdersAction::class);
        $router->get('/events/{event_id}/box-office/orders/{order_public_id}', GetBoxOfficeOrderAction::class);
        $router->get('/events/{event_id}/box-office/operators', GetBoxOfficeOperatorsAction::class);
        $router->post('/events/{event_id}/box-office/operators', CreateBoxOfficeOperatorAction::class);
        $router->patch('/events/{event_id}/box-office/operators/{user_id}', UpdateBoxOfficeOperatorAction::class);

        // Box Office print queue, pulled by the relay on a venue computer
        $router->post('/events/{event_id}/box-office/print-jobs', EnqueueKioskPrintJobsAction::class);
        $router->get('/events/{event_id}/box-office/print-relay', GetKioskPrintRelayStatusAction::class);
        $router->post('/events/{event_id}/box-office/print-relay/token', GenerateKioskPrintRelayTokenAction::class);

        // Orders
        $router->get('/events/{event_id}/orders', GetOrdersAction::class);
        $router->get('/events/{event_id}/orders/{order_id}', GetOrderAction::class);
        $router->put('/events/{event_id}/orders/{order_id}', EditOrderAction::class);
        $router->post('/events/{event_id}/orders/{order_id}/message', MessageOrderAction::class);
        $router->post('/events/{event_id}/orders/{order_id}/refund', RefundOrderAction::class);
        $router->post('/events/{event_id}/orders/{order_id}/resend_confirmation', ResendOrderConfirmationAction::class);
        $router->post('/events/{event_id}/orders/{order_id}/cancel', CancelOrderAction::class);
        $router->post('/events/{event_id}/orders/{order_id}/mark-as-paid', MarkOrderAsPaidAction::class);
        $router->post('/events/{event_id}/orders/export', ExportOrdersAction::class);
        $router->get('/events/{event_id}/orders/{order_id}/invoice', DownloadOrderInvoiceAction::class);

        // Questions
        $router->post('/events/{event_id}/questions', CreateQuestionAction::class);
        $router->put('/events/{event_id}/questions/{question_id}', EditQuestionAction::class);
        $router->get('/events/{event_id}/questions/{question_id}', GetQuestionAction::class);
        $router->delete('/events/{event_id}/questions/{question_id}', DeleteQuestionAction::class);
        $router->get('/events/{event_id}/questions', GetQuestionsAction::class);
        $router->post('/events/{event_id}/questions/export', ExportOrdersAction::class);
        $router->post('/events/{event_id}/questions/sort', SortQuestionsAction::class);
        $router->put('/events/{event_id}/questions/{question_id}/answers/{answer_id}', EditQuestionAnswerAction::class);
        $router->match(['get', 'post'], '/events/{event_id}/questions/answers/export', ExportQuestionAnswersAction::class);

        // Images
        $router->post('/events/{event_id}/images', CreateEventImageAction::class);
        $router->get('/events/{event_id}/images', GetEventImagesAction::class);
        $router->delete('/events/{event_id}/images/{image_id}', DeleteEventImageAction::class);
        $router->post('/events/{event_id}/cover-video', UploadEventCoverVideoAction::class);

        // Promo Codes
        $router->post('/events/{event_id}/promo-codes', CreatePromoCodeAction::class);
        $router->put('/events/{event_id}/promo-codes/{promo_code_id}', UpdatePromoCodeAction::class);
        $router->get('/events/{event_id}/promo-codes', GetPromoCodesAction::class);
        $router->get('/events/{event_id}/promo-codes/{promo_code_id}', GetPromoCodeAction::class);
        $router->delete('/events/{event_id}/promo-codes/{promo_code_id}', DeletePromoCodeAction::class);

        // Affiliates
        $router->post('/events/{event_id}/affiliates', CreateAffiliateAction::class);
        $router->put('/events/{event_id}/affiliates/{affiliate_id}', UpdateAffiliateAction::class);
        $router->get('/events/{event_id}/affiliates', GetAffiliatesAction::class);
        $router->get('/events/{event_id}/affiliates/{affiliate_id}', GetAffiliateAction::class);
        $router->delete('/events/{event_id}/affiliates/{affiliate_id}', DeleteAffiliateAction::class);
        $router->post('/events/{event_id}/affiliates/export', ExportAffiliatesAction::class);

        // Messages
        $router->post('/events/{event_id}/messages', SendMessageAction::class);
        $router->get('/events/{event_id}/messages', GetMessagesAction::class);
        $router->post('/events/{event_id}/messages/{message_id}/cancel', CancelMessageAction::class);
        $router->get('/events/{event_id}/messages/{message_id}/recipients', GetMessageRecipientsAction::class);

        // Event Settings
        $router->get('/events/{event_id}/daily-report', GetEventDailyReportAction::class);
        $router->put('/events/{event_id}/daily-report', UpdateEventDailyReportAction::class);
        $router->get('/events/{event_id}/settings', GetEventSettingsAction::class);
        $router->put('/events/{event_id}/settings', EditEventSettingsAction::class);
        $router->patch('/events/{event_id}/settings', PartialEditEventSettingsAction::class);
        $router->get('/events/{event_id}/pages', GetEventPagesAction::class);
        $router->put('/events/{event_id}/pages', UpdateEventPagesAction::class);
        $router->get('/events/{event_id}/settings/platform-fee-preview', GetPlatformFeePreviewAction::class);

        // Capacity Assignments
        $router->post('/events/{event_id}/capacity-assignments', CreateCapacityAssignmentAction::class);
        $router->get('/events/{event_id}/capacity-assignments', GetCapacityAssignmentsAction::class);
        $router->get('/events/{event_id}/capacity-assignments/{capacity_assignment_id}', GetCapacityAssignmentAction::class);
        $router->put('/events/{event_id}/capacity-assignments/{capacity_assignment_id}', UpdateCapacityAssignmentAction::class);
        $router->delete('/events/{event_id}/capacity-assignments/{capacity_assignment_id}', DeleteCapacityAssignmentAction::class);

        // Check-In Lists
        $router->post('/events/{event_id}/check-in-lists', CreateCheckInListAction::class);
        $router->get('/events/{event_id}/check-in-lists', GetCheckInListsAction::class);
        $router->get('/events/{event_id}/check-in-lists/{check_in_list_id}', GetCheckInListAction::class);
        $router->put('/events/{event_id}/check-in-lists/{check_in_list_id}', UpdateCheckInListAction::class);
        $router->delete('/events/{event_id}/check-in-lists/{check_in_list_id}', DeleteCheckInListAction::class);

        // Webhooks
        $router->post('/events/{event_id}/webhooks', CreateWebhookAction::class);
        $router->get('/events/{event_id}/webhooks', GetWebhooksAction::class);
        $router->put('/events/{event_id}/webhooks/{webhook_id}', EditWebhookAction::class);
        $router->get('/events/{event_id}/webhooks/{webhook_id}', GetWebhookAction::class);
        $router->delete('/events/{event_id}/webhooks/{webhook_id}', DeleteWebhookAction::class);
        $router->get('/events/{event_id}/webhooks/{webhook_id}/logs', GetWebhookLogsAction::class);

        // Reports
        $router->get('/events/{event_id}/reports/{report_type}', GetReportAction::class);

        // Waitlist
        $router->get('/events/{event_id}/waitlist', GetWaitlistEntriesAction::class);
        $router->get('/events/{event_id}/feedback/export', ExportEventFeedbackAction::class);
        $router->get('/events/{event_id}/waitlist/stats', GetWaitlistStatsAction::class);
        $router->post('/events/{event_id}/waitlist/offer-next', OfferWaitlistEntryAction::class);
        $router->delete('/events/{event_id}/waitlist/{entry_id}', CancelWaitlistEntryAction::class);

        // Images
        $router->post('/images', CreateImageAction::class);
        $router->delete('/images/{image_id}', DeleteImageAction::class);
    }
);

$router->prefix('/admin')->middleware(['auth:api'])->group(
    function (Router $router): void {
        $router->get('/stats', GetAdminStatsAction::class);
        $router->get('/dashboard', GetAdminDashboardDataAction::class);
        $router->get('/attribution/stats', GetUtmAttributionStatsAction::class);
        $router->get('/accounts', GetAllAdminAccountsAction::class);
        $router->get('/accounts/{account_id}', GetAdminAccountAction::class);
        $router->put('/accounts/{account_id}/vat-settings', UpdateAdminAccountVatSettingAction::class);
        $router->put('/accounts/{account_id}/configuration', AssignConfigurationAction::class);
        $router->get('/accounts/{account_id}/organizers', GetAdminAccountOrganizersAction::class);
        $router->put('/accounts/{account_id}/organizers/{organizer_id}/custom-domain', UpdateAdminOrganizerCustomDomainAction::class);
        $router->put('/accounts/{account_id}/organizers/{organizer_id}/homepage-template', UpdateAdminOrganizerHomepageTemplateAction::class);
        $router->put('/accounts/{account_id}/organizers/{organizer_id}/site-content', UpdateAdminOrganizerSiteContentAction::class);
        $router->get('/configurations', GetAllConfigurationsAction::class);
        $router->post('/configurations', CreateConfigurationAction::class);
        $router->put('/configurations/{configuration_id}', UpdateConfigurationAction::class);
        $router->delete('/configurations/{configuration_id}', DeleteConfigurationAction::class);
        $router->get('/users', GetAllUsersAction::class);
        $router->get('/events', GetAllAdminEventsAction::class);
        $router->get('/events/upcoming', GetUpcomingEventsAction::class);
        $router->get('/orders', GetAllOrdersAction::class);
        $router->post('/impersonate/{user_id}', StartImpersonationAction::class);
        $router->post('/stop-impersonation', StopImpersonationAction::class);

        // Failed Jobs
        $router->get('/failed-jobs', GetAllFailedJobsAction::class);
        $router->delete('/failed-jobs/{jobId}', DeleteFailedJobAction::class);
        $router->delete('/failed-jobs', DeleteAllFailedJobsAction::class);
        $router->post('/failed-jobs/{jobId}/retry', RetryFailedJobAction::class);
        $router->post('/failed-jobs/retry-all', RetryAllFailedJobsAction::class);

        // Messages
        $router->get('/messages', GetAllAdminMessagesAction::class);
        $router->post('/messages/{message_id}/approve', ApproveMessageAction::class);

        // Messaging Tiers
        $router->get('/messaging-tiers', GetMessagingTiersAction::class);
        $router->put('/accounts/{account_id}/messaging-tier', UpdateAccountMessagingTierAction::class);

        // System Info
        $router->get('/system-info', GetSystemInfoAction::class);
    }
);

/**
 * Kiosk print relay (venue computer, authenticated by its relay bearer token)
 */
$router->prefix('/print-relay')->middleware('throttle:kiosk-print-relay')->group(
    function (Router $router): void {
        $router->get('/jobs', GetPendingKioskPrintJobsAction::class);
        $router->post('/jobs/{job_id}/ack', AcknowledgeKioskPrintJobAction::class)->where('job_id', '[0-9]+');
    }
);

/**
 * PICHA Booth ticket verification (server to server, X-Booth-Key header)
 */
$router->prefix('/internal/booth')->middleware('throttle:600,1')->group(
    function (Router $router): void {
        $router->get('/events/{event_id}/tickets/{attendee_public_id}', VerifyBoothTicketAction::class)
            ->where('event_id', '[0-9]+');
        $router->get('/events/{event_id}/tickets/{attendee_public_id}/contacts', GetBoothTicketContactsAction::class)
            ->where('event_id', '[0-9]+')
            ->middleware('throttle:60,1,booth-contacts');
    }
);

/**
 * Public routes
 */
$router->prefix('/public')->group(
    function (Router $router): void {
        // Events
        $router->get('/events/{event_id}', GetEventPublicAction::class);
        $router->get('/events/{event_id}/pages', GetEventPagesPublicAction::class);
        $router->post('/events/{event_id}/page-signals', TrackMetaPageEventActionPublic::class)
            ->where('event_id', '[0-9]+')
            ->middleware('throttle:60,1');
        $router->get('/events/{event_id}/recent-purchases', GetRecentEventPurchasesActionPublic::class)
            ->where('event_id', '[0-9]+')
            ->middleware('throttle:30,1');

        // Organizers
        $router->get('/organizers/{organizer_id}', GetPublicOrganizerAction::class);
        $router->get('/organizers/{organizer_id}/events', GetOrganizerEventsPublicAction::class);
        $router->post('/organizers/{organizer_id}/contact', SendOrganizerContactMessagePublicAction::class)
            ->middleware('throttle:5,1,organizer-contact');

        // SMS mailing list (form of a client site, e.g. wawasalegy.com)
        $router->post('/organizers/{organizer_id}/inscriptions', SubscribeToSmsListPublicAction::class)
            ->where('organizer_id', '[0-9]+')
            ->middleware('throttle:10,1,sms-inscriptions');

        // Live chat (« Assistance en direct »): the session id travels in the X-Chat-Session header, never in the URL
        $router->get('/organizers/{organizer_id}/live-chat', GetLiveChatConfigPublicAction::class)
            ->middleware('throttle:60,1,live-chat-config');
        $router->post('/organizers/{organizer_id}/live-chat/sessions', StartLiveChatPublicAction::class)
            ->middleware('throttle:10,1,live-chat-start');
        $router->get('/live-chat/messages', GetLiveChatMessagesPublicAction::class)
            ->middleware('throttle:30,1,live-chat-read');
        $router->post('/live-chat/messages', PostLiveChatMessagePublicAction::class)
            ->middleware('throttle:20,1,live-chat-post');
        $router->post('/live-chat/contact', SubmitLiveChatContactPublicAction::class)
            ->middleware('throttle:10,1,live-chat-contact');
        $router->post('/live-chat/refund/request', RequestLiveChatRefundCodePublicAction::class)
            ->middleware('throttle:20,1,live-chat-refund');
        $router->post('/live-chat/refund/verify', VerifyLiveChatRefundCodePublicAction::class)
            ->middleware('throttle:20,1,live-chat-refund');
        $router->post('/live-chat/refund/confirm', ConfirmLiveChatRefundPublicAction::class)
            ->middleware('throttle:20,1,live-chat-refund');
        $router->get('/refund-approvals/{request_id}', GetRefundApprovalPublicAction::class)
            ->where('request_id', '[0-9]+')
            ->middleware('throttle:30,1,refund-approval');
        $router->post('/refund-approvals/{request_id}/decision', DecideRefundPublicAction::class)
            ->where('request_id', '[0-9]+')
            ->middleware('throttle:10,1,refund-approval');
        $router->get('/custom-domains/{domain}', GetOrganizerByCustomDomainPublicAction::class);

        // Loyalty cards
        $router->get('/organizers/{organizer_id}/loyalty-program', GetLoyaltyProgramPublicAction::class)
            ->where('organizer_id', '[0-9]+')
            ->middleware('throttle:60,1');
        $router->post('/organizers/{organizer_id}/loyalty-cards', EnrollLoyaltyCardPublicAction::class)
            ->where('organizer_id', '[0-9]+')
            ->middleware('throttle:10,1');
        $router->get('/loyalty-cards/{public_id}/apple-pass', GetLoyaltyApplePassPublicAction::class)
            ->where('public_id', '[A-Za-z0-9]{16,40}')
            ->middleware('throttle:30,1');
        $router->get('/loyalty-cards/{public_id}/google-pass', GetLoyaltyGooglePassPublicAction::class)
            ->where('public_id', '[A-Za-z0-9]{16,40}')
            ->middleware('throttle:30,1');
        $router->get('/loyalty-cards/{public_id}/qr.png', GetLoyaltyCardQrPublicAction::class)
            ->where('public_id', '[A-Za-z0-9]{16,40}')
            ->middleware('throttle:30,1');

        // Facebook / Instagram connection (Meta OAuth redirect)
        $router->get('/social/meta/callback', HandleMetaOAuthCallbackActionPublic::class)
            ->middleware('throttle:20,1');
        $router->get('/social/meta/webhook', VerifyMetaWebhookActionPublic::class)
            ->middleware('throttle:30,1');
        $router->post('/social/meta/webhook', ReceiveMetaWebhookActionPublic::class)
            ->middleware('throttle:600,1');
        $router->get('/social/media/{media_id}/{file_name}', GetSocialMediaActionPublic::class)
            ->where('media_id', '[0-9]+')
            ->where('file_name', 'media-[0-9]+\\.(jpg|png|mp4|mov)')
            ->middleware(['signed:relative', 'throttle:120,1'])
            ->name(SocialMediaUrlGenerator::ROUTE_NAME);

        // QR codes
        $router->get('/qr-links/{short_id}', GetQrLinkPublicAction::class)
            ->where('short_id', '[A-Za-z0-9-]{3,32}');
        $router->post('/qr-links/{short_id}/visits', RecordQrLinkVisitPublicAction::class)
            ->where('short_id', '[A-Za-z0-9-]{3,32}')
            ->middleware('throttle:60,1');

        // Personal contact links (?c=)
        $router->post('/contact-links/{code}/visits', RecordContactLinkVisitPublicAction::class)
            ->where('code', '[A-Za-z0-9]{6,16}')
            ->middleware('throttle:60,1');

        // Private organizer calendars (first name or one-time SMS code, then a one year access key in the X-Acces-Calendrier header)
        $router->post('/calendriers/{slug}/consulter', ConsultOrganizerCalendarActionPublic::class)
            ->where('slug', OrganizerCalendarResolver::SLUG_PATTERN)
            ->middleware('throttle:organizer-calendar-consult');
        $router->post('/calendriers/{slug}/code', RequestOrganizerCalendarCodeActionPublic::class)
            ->where('slug', OrganizerCalendarResolver::SLUG_PATTERN)
            ->middleware('throttle:organizer-calendar-code');
        $router->post('/calendriers/{slug}/verifier', VerifyOrganizerCalendarCodeActionPublic::class)
            ->where('slug', OrganizerCalendarResolver::SLUG_PATTERN)
            ->middleware('throttle:organizer-calendar-verify');
        $router->get('/calendriers/{slug}', GetOrganizerCalendarActionPublic::class)
            ->where('slug', OrganizerCalendarResolver::SLUG_PATTERN)
            ->middleware('throttle:organizer-calendar-read');
        $router->get('/calendriers/{slug}/page', GetOrganizerCalendarPageActionPublic::class)
            ->where('slug', OrganizerCalendarResolver::SLUG_PATTERN);
        $router->get('/calendriers/{slug}/medias/{media_id}/{file_name}', DownloadOrganizerCalendarMediaActionPublic::class)
            ->where(['slug' => OrganizerCalendarResolver::SLUG_PATTERN, 'media_id' => '[0-9]+', 'file_name' => '[A-Za-z0-9._-]+'])
            ->withoutMiddleware('throttle:api')
            ->middleware(['signed:relative', 'throttle:organizer-calendar-media'])
            ->name(OrganizerCalendarMediaUrlGenerator::ROUTE_NAME);

        // Demo requests
        $router->post('/demo-requests', SendDemoRequestPublicAction::class)
            ->middleware('throttle:5,1');

        // Case study statistics (token protected, used by the case studies GitHub Action)
        $router->get('/case-study-stats', GetCaseStudyStatsAction::class)
            ->middleware('throttle:10,1');

        // Products
        $router->get('/events/{event_id}/products', GetEventPublicAction::class);

        // Orders
        $router->post('/events/{event_id}/order', CreateOrderActionPublic::class);
        $router->put('/events/{event_id}/order/{order_short_id}', CompleteOrderActionPublic::class);
        $router->get('/events/{event_id}/order/{order_short_id}', GetOrderActionPublic::class);
        $router->post('/events/{event_id}/order/{order_short_id}/abandon', AbandonOrderActionPublic::class);
        $router->get('/events/{event_id}/order/{order_short_id}/refund-protection', GetOrderRefundProtectionActionPublic::class);
        $router->put('/events/{event_id}/order/{order_short_id}/refund-protection', UpdateOrderRefundProtectionActionPublic::class);
        $router->get('/events/{event_id}/order/{order_short_id}/existing-order', CheckExistingOrderActionPublic::class)
            ->middleware('throttle:existing-order-check');
        $router->post('/events/{event_id}/order/{order_short_id}/await-offline-payment', TransitionOrderToOfflinePaymentPublicAction::class);
        $router->get('/events/{event_id}/order/{order_short_id}/invoice', DownloadOrderInvoicePublicAction::class);
        $router->post('/events/{event_id}/order/{order_short_id}/question-files', UploadQuestionAnswerFilePublicAction::class)
            ->middleware('throttle:20,1');

        // Attendees
        $router->get('/events/{event_id}/attendees/{attendee_short_id}', GetAttendeeActionPublic::class);
        $router->get('/events/{event_id}/attendees/{attendee_short_id}/ticket.png', GetAttendeeTicketImageActionPublic::class)
            ->middleware('throttle:60,1');
        $router->get('/events/{event_id}/attendees/{attendee_short_id}/attendance', GetAttendeeAttendanceActionPublic::class)
            ->middleware('throttle:30,1');
        $router->post('/events/{event_id}/attendees/{attendee_short_id}/attendance/confirm', ConfirmAttendeeAttendanceActionPublic::class)
            ->middleware('throttle:10,1');
        $router->post('/events/{event_id}/attendees/{attendee_short_id}/attendance/cancel', CancelAttendeeAttendanceActionPublic::class)
            ->middleware('throttle:10,1');
        $router->post('/events/{event_id}/attendees/{attendee_short_id}/attendance/guest', AddAttendeeGuestActionPublic::class)
            ->middleware('throttle:10,1');
        $router->post('/events/{event_id}/attendance-access', RequestAttendanceAccessCodeActionPublic::class)
            ->middleware('throttle:10,1');
        $router->post('/events/{event_id}/attendance-access/verify', VerifyAttendanceAccessCodeActionPublic::class)
            ->middleware('throttle:10,1');

        // Newsletter
        $router->post('/events/{event_id}/newsletter-subscriptions', SubscribeToOrganizerNewsletterPublicAction::class)
            ->middleware('throttle:5,1');

        // Page « Merci + avis »
        $router->post('/events/{event_id}/feedback', SubmitEventFeedbackActionPublic::class)
            ->middleware('throttle:10,1');
        $router->post('/events/{event_id}/presence', SubmitEventPresenceActionPublic::class)
            ->middleware('throttle:60,1');

        // Waitlist
        $router->post('/events/{event_id}/waitlist', CreateWaitlistEntryActionPublic::class)
            ->middleware('throttle:10,1');
        $router->delete('/events/{event_id}/waitlist/{token}', CancelWaitlistEntryActionPublic::class)
            ->middleware('throttle:10,1');

        // Promo codes
        $router->get('/events/{event_id}/promo-codes/{promo_code}', GetPromoCodePublic::class);

        // Stripe payment gateway
        $router->post('/events/{event_id}/order/{order_short_id}/stripe/payment_intent', CreatePaymentIntentActionPublic::class);
        $router->get('/events/{event_id}/order/{order_short_id}/stripe/payment_intent', GetPaymentIntentActionPublic::class);

        // Questions
        $router->get('/events/{event_id}/questions', GetQuestionsPublicAction::class);

        // Webhooks
        $router->post('/webhooks/stripe', StripeIncomingWebhookAction::class);
        $router->post('/webhooks/httpsms/{webhook_token}', HttpSmsIncomingWebhookAction::class)
            ->where('webhook_token', '[A-Za-z0-9]{20,64}')
            ->middleware('throttle:120,1');
        $router->post('/webhooks/chatwoot/{webhook_token}', ChatwootIncomingWebhookAction::class)
            ->where('webhook_token', '[A-Za-z0-9]{32,64}')
            ->middleware('throttle:120,1');

        // Check-In
        $router->get('/check-in-lists/{check_in_list_short_id}', GetCheckInListPublicAction::class);
        $router->get('/check-in-lists/{check_in_list_short_id}/stats', GetCheckInListStatsPublicAction::class);
        $router->get('/check-in-lists/{check_in_list_short_id}/attendees', GetCheckInListAttendeesPublicAction::class);
        $router->get('/check-in-lists/{check_in_list_short_id}/attendees/{attendee_public_id}', GetCheckInListAttendeePublicAction::class);
        $router->post('/check-in-lists/{check_in_list_short_id}/check-ins', CreateAttendeeCheckInPublicAction::class);
        $router->delete('/check-in-lists/{check_in_list_short_id}/check-ins/{check_in_short_id}', DeleteAttendeeCheckInPublicAction::class);

        // Color themes
        $router->get('/color-themes', GetColorThemesAction::class);

        // Server time
        $router->get('/server-time', GetServerTimeActionPublic::class)
            ->middleware('throttle:60,1');

        // Ticket Lookup
        $router->post('/ticket-lookup', SendTicketLookupEmailAction::class)
            ->middleware('throttle:5,1');
        $router->get('/ticket-lookup/{token}', GetOrdersByLookupTokenAction::class);

        // Self-service order and attendee edits
        $router->prefix('/events/{event_id}/order/{order_short_id}')->group(function (Router $router): void {
            $router->patch('/', EditOrderPublicAction::class)->middleware('throttle:self-service-edit');
            $router->post('/resend-confirmation', ResendOrderConfirmationPublicAction::class)->middleware('throttle:self-service-email');

            $router->patch('/attendees/{attendee_short_id}', EditAttendeePublicAction::class)->middleware('throttle:self-service-edit');
            $router->post('/attendees/{attendee_short_id}/resend-ticket', ResendAttendeeTicketPublicAction::class)->middleware('throttle:self-service-email');
        });

        // Sitemap
        $router->get('/sitemap.xml', GetSitemapIndexAction::class);
        $router->get('/sitemap-events-{page}.xml', GetSitemapEventsAction::class)->where('page', '[0-9]+');
        $router->get('/sitemap-organizers-{page}.xml', GetSitemapOrganizersAction::class)->where('page', '[0-9]+');
    }
);

$router->get('/question-files/{file_id}/download', DownloadQuestionAnswerFileAction::class)
    ->where('file_id', '[0-9]+')
    ->middleware(['signed:relative', 'throttle:60,1'])
    ->name(QuestionAnswerFileUrlGenerator::DOWNLOAD_ROUTE_NAME);

include_once __DIR__ . '/mail.php';

// Apple Wallet web service (device registration and pass updates) for loyalty cards
Illuminate\Support\Facades\Route::mobilePass();
