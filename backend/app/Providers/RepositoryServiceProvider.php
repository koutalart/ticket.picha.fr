<?php

declare(strict_types=1);

namespace HiEvents\Providers;

use HiEvents\Repository\Eloquent\AccountAttributionRepository;
use HiEvents\Repository\Eloquent\AccountConfigurationRepository;
use HiEvents\Repository\Eloquent\AccountMessagingTierRepository;
use HiEvents\Repository\Eloquent\AccountRepository;
use HiEvents\Repository\Eloquent\AccountStripePlatformRepository;
use HiEvents\Repository\Eloquent\AccountUserRepository;
use HiEvents\Repository\Eloquent\AccountVatSettingRepository;
use HiEvents\Repository\Eloquent\AffiliateRepository;
use HiEvents\Repository\Eloquent\AttendeeCheckInRepository;
use HiEvents\Repository\Eloquent\AttendeeRepository;
use HiEvents\Repository\Eloquent\BoxOfficeSaleRepository;
use HiEvents\Repository\Eloquent\CapacityAssignmentRepository;
use HiEvents\Repository\Eloquent\CheckInListRepository;
use HiEvents\Repository\Eloquent\EmailTemplateRepository;
use HiEvents\Repository\Eloquent\EventBoxOfficeOperatorRepository;
use HiEvents\Repository\Eloquent\EventFeedbackRepository;
use HiEvents\Repository\Eloquent\EventPresenceRepository;
use HiEvents\Repository\Eloquent\EventViewerRepository;
use HiEvents\Repository\Eloquent\EventDailyStatisticRepository;
use HiEvents\Repository\Eloquent\EventRepository;
use HiEvents\Repository\Eloquent\EventSettingsRepository;
use HiEvents\Repository\Eloquent\EventStatisticRepository;
use HiEvents\Repository\Eloquent\ImageRepository;
use HiEvents\Repository\Eloquent\InvoiceRepository;
use HiEvents\Repository\Eloquent\MessageRepository;
use HiEvents\Repository\Eloquent\OrderApplicationFeeRepository;
use HiEvents\Repository\Eloquent\OrderAuditLogRepository;
use HiEvents\Repository\Eloquent\OrderItemRepository;
use HiEvents\Repository\Eloquent\OrderPaymentPlatformFeeRepository;
use HiEvents\Repository\Eloquent\OrderRefundRepository;
use HiEvents\Repository\Eloquent\OrganizerPlatformBalanceDeductionRepository;
use HiEvents\Repository\Eloquent\OrganizerPlatformBalanceRepository;
use HiEvents\Repository\Eloquent\OrderRepository;
use HiEvents\Repository\Eloquent\OrganizerRepository;
use HiEvents\Repository\Eloquent\OrganizerSettingsRepository;
use HiEvents\Repository\Eloquent\OutgoingMessageRepository;
use HiEvents\Repository\Eloquent\PasswordResetRepository;
use HiEvents\Repository\Eloquent\PasswordResetTokenRepository;
use HiEvents\Repository\Eloquent\BoxOfficePrinterPreferenceRepository;
use HiEvents\Repository\Eloquent\KioskPrintJobRepository;
use HiEvents\Repository\Eloquent\KioskPrintRelayRepository;
use HiEvents\Repository\Eloquent\PrintJobRepository;
use HiEvents\Repository\Eloquent\ProductCategoryRepository;
use HiEvents\Repository\Eloquent\ProductPriceRepository;
use HiEvents\Repository\Eloquent\ProductRepository;
use HiEvents\Repository\Eloquent\PromoCodeRepository;
use HiEvents\Repository\Eloquent\LoyaltyCardRepository;
use HiEvents\Repository\Eloquent\LoyaltyProgramRepository;
use HiEvents\Repository\Eloquent\QrCampaignRepository;
use HiEvents\Repository\Eloquent\OrganizerFontRepository;
use HiEvents\Repository\Eloquent\OrganizerSmsSettingRepository;
use HiEvents\Repository\Eloquent\OrganizerSocialConnectionRepository;
use HiEvents\Repository\Eloquent\SocialPostRepository;
use HiEvents\Repository\Eloquent\SocialMediaFileRepository;
use HiEvents\Repository\Eloquent\SocialFeedItemRepository;
use HiEvents\Repository\Eloquent\SocialCommentRepository;
use HiEvents\Repository\Eloquent\SmsAssistantCallRepository;
use HiEvents\Repository\Eloquent\LiveChatMessageRepository;
use HiEvents\Repository\Eloquent\LiveChatRefundRequestRepository;
use HiEvents\Repository\Eloquent\LiveChatRefundRequestLogRepository;
use HiEvents\Repository\Eloquent\AssistantActionRepository;
use HiEvents\Repository\Eloquent\LiveChatTicketResendRequestRepository;
use HiEvents\Repository\Eloquent\LiveChatQuestionRepository;
use HiEvents\Repository\Eloquent\EventAssistantFactRepository;
use HiEvents\Repository\Eloquent\EventAssistantSnapshotRepository;
use HiEvents\Repository\Eloquent\LiveChatSessionRepository;
use HiEvents\Repository\Eloquent\SmsConversationRepository;
use HiEvents\Repository\Eloquent\SmsCustomerDirectoryRepository;
use HiEvents\Repository\Eloquent\SmsMessageRepository;
use HiEvents\Repository\Eloquent\SmsCampaignRecipientRepository;
use HiEvents\Repository\Eloquent\SmsCampaignRepository;
use HiEvents\Repository\Eloquent\SmsOptOutRepository;
use HiEvents\Repository\Eloquent\SmsSubscriptionRepository;
use HiEvents\Repository\Eloquent\OrganizerTeamContactRepository;
use HiEvents\Repository\Eloquent\OrganizerTeamNudgeRepository;
use HiEvents\Repository\Eloquent\EventDailyReportRepository;
use HiEvents\Repository\Eloquent\SmsCancellationConfirmationRepository;
use HiEvents\Repository\Eloquent\SmsRegistrationConfirmationRepository;
use HiEvents\Repository\Eloquent\SmsCheckinWelcomeRepository;
use HiEvents\Repository\Eloquent\OrganizerNewsletterSubscriberRepository;
use HiEvents\Repository\Eloquent\SmsReplyTemplateRepository;
use HiEvents\Repository\Eloquent\SmsLineKeywordRepository;
use HiEvents\Repository\Eloquent\SmsLineFormerMemberRepository;
use HiEvents\Repository\Eloquent\SmsUnattributedMessageRepository;
use HiEvents\Repository\Eloquent\SmsUnattributedOutboundMessageRepository;
use HiEvents\Repository\Eloquent\SmsWatchdogAlertRepository;
use HiEvents\Repository\Eloquent\OrganizerCalendarAccessRepository;
use HiEvents\Repository\Eloquent\OrganizerCalendarCodeRepository;
use HiEvents\Repository\Eloquent\OrganizerCalendarConsultationRepository;
use HiEvents\Repository\Eloquent\OrganizerCalendarMediaRepository;
use HiEvents\Repository\Eloquent\OrganizerCalendarRepository;
use HiEvents\Repository\Eloquent\QrLinkRepository;
use HiEvents\Repository\Eloquent\QrLinkVisitRepository;
use HiEvents\Repository\Eloquent\QuestionAndAnswerViewRepository;
use HiEvents\Repository\Eloquent\QuestionAnswerFileRepository;
use HiEvents\Repository\Eloquent\QuestionAnswerRepository;
use HiEvents\Repository\Eloquent\QuestionRepository;
use HiEvents\Repository\Eloquent\StripeCustomerRepository;
use HiEvents\Repository\Eloquent\StripePaymentsRepository;
use HiEvents\Repository\Eloquent\StripePayoutsRepository;
use HiEvents\Repository\Eloquent\TaxAndFeeRepository;
use HiEvents\Repository\Eloquent\TicketLookupTokenRepository;
use HiEvents\Repository\Eloquent\UserRepository;
use HiEvents\Repository\Eloquent\WaitlistEntryRepository;
use HiEvents\Repository\Eloquent\ContactRepository;
use HiEvents\Repository\Eloquent\ContactLinkVisitRepository;
use HiEvents\Repository\Eloquent\ContactNoteRepository;
use HiEvents\Repository\Eloquent\ContactTagRepository;
use HiEvents\Repository\Eloquent\ContactTagAssignmentRepository;
use HiEvents\Repository\Eloquent\ContactImportRepository;
use HiEvents\Repository\Eloquent\WebhookLogRepository;
use HiEvents\Repository\Eloquent\WebhookRepository;
use HiEvents\Repository\Eloquent\CaseStudyStatsRepository;
use HiEvents\Repository\Interfaces\CaseStudyStatsRepositoryInterface;
use HiEvents\Repository\Interfaces\AccountAttributionRepositoryInterface;
use HiEvents\Repository\Interfaces\AccountConfigurationRepositoryInterface;
use HiEvents\Repository\Interfaces\AccountMessagingTierRepositoryInterface;
use HiEvents\Repository\Interfaces\AccountRepositoryInterface;
use HiEvents\Repository\Interfaces\AccountStripePlatformRepositoryInterface;
use HiEvents\Repository\Interfaces\AccountUserRepositoryInterface;
use HiEvents\Repository\Interfaces\AccountVatSettingRepositoryInterface;
use HiEvents\Repository\Interfaces\AffiliateRepositoryInterface;
use HiEvents\Repository\Interfaces\AttendeeCheckInRepositoryInterface;
use HiEvents\Repository\Interfaces\AttendeeRepositoryInterface;
use HiEvents\Repository\Interfaces\BoxOfficeSaleRepositoryInterface;
use HiEvents\Repository\Interfaces\CapacityAssignmentRepositoryInterface;
use HiEvents\Repository\Interfaces\CheckInListRepositoryInterface;
use HiEvents\Repository\Interfaces\EmailTemplateRepositoryInterface;
use HiEvents\Repository\Interfaces\EventBoxOfficeOperatorRepositoryInterface;
use HiEvents\Repository\Interfaces\EventFeedbackRepositoryInterface;
use HiEvents\Repository\Interfaces\EventPresenceRepositoryInterface;
use HiEvents\Repository\Interfaces\EventViewerRepositoryInterface;
use HiEvents\Repository\Interfaces\EventDailyStatisticRepositoryInterface;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\EventSettingsRepositoryInterface;
use HiEvents\Repository\Interfaces\EventStatisticRepositoryInterface;
use HiEvents\Repository\Interfaces\ImageRepositoryInterface;
use HiEvents\Repository\Interfaces\InvoiceRepositoryInterface;
use HiEvents\Repository\Interfaces\MessageRepositoryInterface;
use HiEvents\Repository\Interfaces\OrderApplicationFeeRepositoryInterface;
use HiEvents\Repository\Interfaces\OrderAuditLogRepositoryInterface;
use HiEvents\Repository\Interfaces\OrderItemRepositoryInterface;
use HiEvents\Repository\Interfaces\OrderPaymentPlatformFeeRepositoryInterface;
use HiEvents\Repository\Interfaces\OrderRefundRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerPlatformBalanceDeductionRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerPlatformBalanceRepositoryInterface;
use HiEvents\Repository\Interfaces\OrderRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerSettingsRepositoryInterface;
use HiEvents\Repository\Interfaces\OutgoingMessageRepositoryInterface;
use HiEvents\Repository\Interfaces\PasswordResetRepositoryInterface;
use HiEvents\Repository\Interfaces\PasswordResetTokenRepositoryInterface;
use HiEvents\Repository\Interfaces\BoxOfficePrinterPreferenceRepositoryInterface;
use HiEvents\Repository\Interfaces\KioskPrintJobRepositoryInterface;
use HiEvents\Repository\Interfaces\KioskPrintRelayRepositoryInterface;
use HiEvents\Repository\Interfaces\PrintJobRepositoryInterface;
use HiEvents\Repository\Interfaces\ProductCategoryRepositoryInterface;
use HiEvents\Repository\Interfaces\ProductPriceRepositoryInterface;
use HiEvents\Repository\Interfaces\ProductRepositoryInterface;
use HiEvents\Repository\Interfaces\PromoCodeRepositoryInterface;
use HiEvents\Repository\Interfaces\LoyaltyCardRepositoryInterface;
use HiEvents\Repository\Interfaces\LoyaltyProgramRepositoryInterface;
use HiEvents\Repository\Interfaces\QrCampaignRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerFontRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerSmsSettingRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerSocialConnectionRepositoryInterface;
use HiEvents\Repository\Interfaces\SocialPostRepositoryInterface;
use HiEvents\Repository\Interfaces\SocialMediaFileRepositoryInterface;
use HiEvents\Repository\Interfaces\SocialFeedItemRepositoryInterface;
use HiEvents\Repository\Interfaces\SocialCommentRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsAssistantCallRepositoryInterface;
use HiEvents\Repository\Interfaces\LiveChatMessageRepositoryInterface;
use HiEvents\Repository\Interfaces\LiveChatRefundRequestRepositoryInterface;
use HiEvents\Repository\Interfaces\LiveChatRefundRequestLogRepositoryInterface;
use HiEvents\Repository\Interfaces\AssistantActionRepositoryInterface;
use HiEvents\Repository\Interfaces\LiveChatTicketResendRequestRepositoryInterface;
use HiEvents\Repository\Interfaces\LiveChatQuestionRepositoryInterface;
use HiEvents\Repository\Interfaces\EventAssistantFactRepositoryInterface;
use HiEvents\Repository\Interfaces\EventAssistantSnapshotRepositoryInterface;
use HiEvents\Repository\Interfaces\LiveChatSessionRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsConversationRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsCustomerDirectoryRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsMessageRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsCampaignRecipientRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsCampaignRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsOptOutRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsSubscriptionRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerTeamContactRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerTeamNudgeRepositoryInterface;
use HiEvents\Repository\Interfaces\EventDailyReportRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsCancellationConfirmationRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsRegistrationConfirmationRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsCheckinWelcomeRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerNewsletterSubscriberRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsReplyTemplateRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsLineKeywordRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsLineFormerMemberRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsUnattributedMessageRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsUnattributedOutboundMessageRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsWatchdogAlertRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerCalendarAccessRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerCalendarCodeRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerCalendarConsultationRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerCalendarMediaRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerCalendarRepositoryInterface;
use HiEvents\Repository\Interfaces\QrLinkRepositoryInterface;
use HiEvents\Repository\Interfaces\QrLinkVisitRepositoryInterface;
use HiEvents\Repository\Interfaces\QuestionAndAnswerViewRepositoryInterface;
use HiEvents\Repository\Interfaces\QuestionAnswerFileRepositoryInterface;
use HiEvents\Repository\Interfaces\QuestionAnswerRepositoryInterface;
use HiEvents\Repository\Interfaces\QuestionRepositoryInterface;
use HiEvents\Repository\Interfaces\StripeCustomerRepositoryInterface;
use HiEvents\Repository\Interfaces\StripePaymentsRepositoryInterface;
use HiEvents\Repository\Interfaces\StripePayoutsRepositoryInterface;
use HiEvents\Repository\Interfaces\TaxAndFeeRepositoryInterface;
use HiEvents\Repository\Interfaces\TicketLookupTokenRepositoryInterface;
use HiEvents\Repository\Interfaces\UserRepositoryInterface;
use HiEvents\Repository\Interfaces\WaitlistEntryRepositoryInterface;
use HiEvents\Repository\Interfaces\ContactRepositoryInterface;
use HiEvents\Repository\Interfaces\ContactLinkVisitRepositoryInterface;
use HiEvents\Repository\Interfaces\ContactNoteRepositoryInterface;
use HiEvents\Repository\Interfaces\ContactTagRepositoryInterface;
use HiEvents\Repository\Interfaces\ContactTagAssignmentRepositoryInterface;
use HiEvents\Repository\Interfaces\ContactImportRepositoryInterface;
use HiEvents\Repository\Interfaces\WebhookLogRepositoryInterface;
use HiEvents\Repository\Interfaces\WebhookRepositoryInterface;
use Illuminate\Support\ServiceProvider;

class RepositoryServiceProvider extends ServiceProvider
{
    /**
     * @todo - find a way to auto-bind these
     */
    private static array $interfaceToConcreteMap = [
        UserRepositoryInterface::class => UserRepository::class,
        AccountRepositoryInterface::class => AccountRepository::class,
        AccountAttributionRepositoryInterface::class => AccountAttributionRepository::class,
        EventRepositoryInterface::class => EventRepository::class,
        ProductRepositoryInterface::class => ProductRepository::class,
        OrderRepositoryInterface::class => OrderRepository::class,
        AttendeeRepositoryInterface::class => AttendeeRepository::class,
        AffiliateRepositoryInterface::class => AffiliateRepository::class,
        QrLinkRepositoryInterface::class => QrLinkRepository::class,
        QrCampaignRepositoryInterface::class => QrCampaignRepository::class,
        LoyaltyProgramRepositoryInterface::class => LoyaltyProgramRepository::class,
        LoyaltyCardRepositoryInterface::class => LoyaltyCardRepository::class,
        OrganizerSmsSettingRepositoryInterface::class => OrganizerSmsSettingRepository::class,
        OrganizerSocialConnectionRepositoryInterface::class => OrganizerSocialConnectionRepository::class,
        SocialPostRepositoryInterface::class => SocialPostRepository::class,
        SocialMediaFileRepositoryInterface::class => SocialMediaFileRepository::class,
        SocialFeedItemRepositoryInterface::class => SocialFeedItemRepository::class,
        SocialCommentRepositoryInterface::class => SocialCommentRepository::class,
        OrganizerFontRepositoryInterface::class => OrganizerFontRepository::class,
        SmsConversationRepositoryInterface::class => SmsConversationRepository::class,
        SmsCustomerDirectoryRepositoryInterface::class => SmsCustomerDirectoryRepository::class,
        SmsMessageRepositoryInterface::class => SmsMessageRepository::class,
        SmsOptOutRepositoryInterface::class => SmsOptOutRepository::class,
        SmsSubscriptionRepositoryInterface::class => SmsSubscriptionRepository::class,
        OrganizerTeamContactRepositoryInterface::class => OrganizerTeamContactRepository::class,
        OrganizerTeamNudgeRepositoryInterface::class => OrganizerTeamNudgeRepository::class,
        EventDailyReportRepositoryInterface::class => EventDailyReportRepository::class,
        SmsRegistrationConfirmationRepositoryInterface::class => SmsRegistrationConfirmationRepository::class,
        SmsCheckinWelcomeRepositoryInterface::class => SmsCheckinWelcomeRepository::class,
        SmsCancellationConfirmationRepositoryInterface::class => SmsCancellationConfirmationRepository::class,
        OrganizerNewsletterSubscriberRepositoryInterface::class => OrganizerNewsletterSubscriberRepository::class,
        SmsCampaignRepositoryInterface::class => SmsCampaignRepository::class,
        SmsCampaignRecipientRepositoryInterface::class => SmsCampaignRecipientRepository::class,
        SmsAssistantCallRepositoryInterface::class => SmsAssistantCallRepository::class,
        LiveChatSessionRepositoryInterface::class => LiveChatSessionRepository::class,
        LiveChatMessageRepositoryInterface::class => LiveChatMessageRepository::class,
        LiveChatRefundRequestRepositoryInterface::class => LiveChatRefundRequestRepository::class,
        LiveChatRefundRequestLogRepositoryInterface::class => LiveChatRefundRequestLogRepository::class,
        AssistantActionRepositoryInterface::class => AssistantActionRepository::class,
        LiveChatTicketResendRequestRepositoryInterface::class => LiveChatTicketResendRequestRepository::class,
        LiveChatQuestionRepositoryInterface::class => LiveChatQuestionRepository::class,
        EventAssistantFactRepositoryInterface::class => EventAssistantFactRepository::class,
        EventAssistantSnapshotRepositoryInterface::class => EventAssistantSnapshotRepository::class,
        SmsReplyTemplateRepositoryInterface::class => SmsReplyTemplateRepository::class,
        SmsLineKeywordRepositoryInterface::class => SmsLineKeywordRepository::class,
        SmsLineFormerMemberRepositoryInterface::class => SmsLineFormerMemberRepository::class,
        SmsUnattributedMessageRepositoryInterface::class => SmsUnattributedMessageRepository::class,
        SmsUnattributedOutboundMessageRepositoryInterface::class => SmsUnattributedOutboundMessageRepository::class,
        SmsWatchdogAlertRepositoryInterface::class => SmsWatchdogAlertRepository::class,
        OrganizerCalendarRepositoryInterface::class => OrganizerCalendarRepository::class,
        OrganizerCalendarMediaRepositoryInterface::class => OrganizerCalendarMediaRepository::class,
        OrganizerCalendarCodeRepositoryInterface::class => OrganizerCalendarCodeRepository::class,
        OrganizerCalendarAccessRepositoryInterface::class => OrganizerCalendarAccessRepository::class,
        OrganizerCalendarConsultationRepositoryInterface::class => OrganizerCalendarConsultationRepository::class,
        QrLinkVisitRepositoryInterface::class => QrLinkVisitRepository::class,
        OrderItemRepositoryInterface::class => OrderItemRepository::class,
        QuestionRepositoryInterface::class => QuestionRepository::class,
        QuestionAnswerRepositoryInterface::class => QuestionAnswerRepository::class,
        QuestionAnswerFileRepositoryInterface::class => QuestionAnswerFileRepository::class,
        StripePaymentsRepositoryInterface::class => StripePaymentsRepository::class,
        PromoCodeRepositoryInterface::class => PromoCodeRepository::class,
        MessageRepositoryInterface::class => MessageRepository::class,
        PasswordResetTokenRepositoryInterface::class => PasswordResetTokenRepository::class,
        PasswordResetRepositoryInterface::class => PasswordResetRepository::class,
        TaxAndFeeRepositoryInterface::class => TaxAndFeeRepository::class,
        ImageRepositoryInterface::class => ImageRepository::class,
        ProductPriceRepositoryInterface::class => ProductPriceRepository::class,
        EventStatisticRepositoryInterface::class => EventStatisticRepository::class,
        EventDailyStatisticRepositoryInterface::class => EventDailyStatisticRepository::class,
        EventSettingsRepositoryInterface::class => EventSettingsRepository::class,
        OrganizerRepositoryInterface::class => OrganizerRepository::class,
        AccountUserRepositoryInterface::class => AccountUserRepository::class,
        CapacityAssignmentRepositoryInterface::class => CapacityAssignmentRepository::class,
        StripeCustomerRepositoryInterface::class => StripeCustomerRepository::class,
        CheckInListRepositoryInterface::class => CheckInListRepository::class,
        AttendeeCheckInRepositoryInterface::class => AttendeeCheckInRepository::class,
        ProductCategoryRepositoryInterface::class => ProductCategoryRepository::class,
        InvoiceRepositoryInterface::class => InvoiceRepository::class,
        OrderRefundRepositoryInterface::class => OrderRefundRepository::class,
        OrganizerPlatformBalanceRepositoryInterface::class => OrganizerPlatformBalanceRepository::class,
        OrganizerPlatformBalanceDeductionRepositoryInterface::class => OrganizerPlatformBalanceDeductionRepository::class,
        WebhookRepositoryInterface::class => WebhookRepository::class,
        WebhookLogRepositoryInterface::class => WebhookLogRepository::class,
        OrderApplicationFeeRepositoryInterface::class => OrderApplicationFeeRepository::class,
        OrderAuditLogRepositoryInterface::class => OrderAuditLogRepository::class,
        OrderPaymentPlatformFeeRepositoryInterface::class => OrderPaymentPlatformFeeRepository::class,
        StripePayoutsRepositoryInterface::class => StripePayoutsRepository::class,
        AccountConfigurationRepositoryInterface::class => AccountConfigurationRepository::class,
        QuestionAndAnswerViewRepositoryInterface::class => QuestionAndAnswerViewRepository::class,
        OutgoingMessageRepositoryInterface::class => OutgoingMessageRepository::class,
        OrganizerSettingsRepositoryInterface::class => OrganizerSettingsRepository::class,
        EmailTemplateRepositoryInterface::class => EmailTemplateRepository::class,
        AccountStripePlatformRepositoryInterface::class => AccountStripePlatformRepository::class,
        AccountVatSettingRepositoryInterface::class => AccountVatSettingRepository::class,
        TicketLookupTokenRepositoryInterface::class => TicketLookupTokenRepository::class,
        AccountMessagingTierRepositoryInterface::class => AccountMessagingTierRepository::class,
        WaitlistEntryRepositoryInterface::class => WaitlistEntryRepository::class,
        ContactRepositoryInterface::class => ContactRepository::class,
        ContactLinkVisitRepositoryInterface::class => ContactLinkVisitRepository::class,
        ContactNoteRepositoryInterface::class => ContactNoteRepository::class,
        ContactTagRepositoryInterface::class => ContactTagRepository::class,
        ContactTagAssignmentRepositoryInterface::class => ContactTagAssignmentRepository::class,
        ContactImportRepositoryInterface::class => ContactImportRepository::class,
        BoxOfficeSaleRepositoryInterface::class => BoxOfficeSaleRepository::class,
        EventBoxOfficeOperatorRepositoryInterface::class => EventBoxOfficeOperatorRepository::class,
        EventFeedbackRepositoryInterface::class => EventFeedbackRepository::class,
        EventPresenceRepositoryInterface::class => EventPresenceRepository::class,
        EventViewerRepositoryInterface::class => EventViewerRepository::class,
        PrintJobRepositoryInterface::class => PrintJobRepository::class,
        BoxOfficePrinterPreferenceRepositoryInterface::class => BoxOfficePrinterPreferenceRepository::class,
        KioskPrintJobRepositoryInterface::class => KioskPrintJobRepository::class,
        KioskPrintRelayRepositoryInterface::class => KioskPrintRelayRepository::class,
        CaseStudyStatsRepositoryInterface::class => CaseStudyStatsRepository::class,
    ];

    public function register(): void
    {
        foreach (self::$interfaceToConcreteMap as $interface => $concrete) {
            $this->app->bind($interface, $concrete);
        }
    }
}
