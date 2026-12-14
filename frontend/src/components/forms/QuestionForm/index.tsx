import {CustomSelect, ItemProps} from "../../common/CustomSelect";
import {t, Trans} from "@lingui/macro";
import {IdParam, ProductCategory, Question, QuestionBelongsToType, QuestionType} from "../../../types.ts";
import {Button, Group, MultiSelect, Select, Switch, TextInput} from "@mantine/core";
import {
    IconAlignBoxLeftTop,
    IconCalendar,
    IconCircleCheck,
    IconFileTypePdf,
    IconForms,
    IconMapPin,
    IconPhone,
    IconReceipt,
    IconSelector,
    IconSquareCheck,
    IconTicket,
    IconTrash,
    IconUser
} from "@tabler/icons-react";
import {UseFormReturnType} from "@mantine/form";
import {Card} from "../../common/Card";
import classes from "./QuestionForm.module.scss";
import {Editor} from "../../common/Editor";
import {useState} from "react";
import {ProductSelector} from "../../common/ProductSelector";
import {useParams} from "react-router";
import {useGetEventQuestions} from "../../../queries/useGetEventQuestions.ts";

const CHOICE_TYPES = [
    QuestionType.CHECKBOX.toString(),
    QuestionType.RADIO.toString(),
    QuestionType.DROPDOWN.toString(),
];

const Condition = ({form, questionId}: { form: UseFormReturnType<any>, questionId?: IdParam }) => {
    const {eventId} = useParams();
    const questionsQuery = useGetEventQuestions(eventId);
    const showIf = form.values.show_if as { question_id: IdParam, values: string[] } | null;

    const candidates = (questionsQuery.data ?? []).filter((question: Question) =>
        CHOICE_TYPES.includes(question.type)
        && String(question.id) !== String(questionId)
        && (form.values.belongs_to === QuestionBelongsToType.PRODUCT || question.belongs_to === QuestionBelongsToType.ORDER)
    );
    const parent = candidates.find((question: Question) => String(question.id) === String(showIf?.question_id));

    if (candidates.length === 0) {
        return null;
    }

    return (
        <Card>
            <Switch
                checked={!!showIf}
                onChange={event => form.setFieldValue('show_if', event.currentTarget.checked
                    ? {question_id: null, values: []}
                    : null)}
                label={t`Show this question only for some answers`}
                description={t`The question appears only if the person gives one of the answers you choose to an earlier question.`}
            />
            {showIf && (
                <>
                    <Select
                        mt={15}
                        label={t`Earlier question`}
                        placeholder={t`Choose a question`}
                        data={candidates.map((question: Question) => ({value: String(question.id), label: question.title}))}
                        value={showIf.question_id ? String(showIf.question_id) : null}
                        onChange={value => form.setFieldValue('show_if', {question_id: value ? Number(value) : null, values: []})}
                        error={form.errors.show_if as string}
                        required
                        searchable
                    />
                    {parent && (
                        <MultiSelect
                            mt={15}
                            label={t`Show when the answer is`}
                            placeholder={t`Choose one or more answers`}
                            data={[...new Set(parent.options ?? [])]}
                            value={showIf.values ?? []}
                            onChange={values => form.setFieldValue('show_if', {...showIf, values})}
                            required
                        />
                    )}
                </>
            )}
        </Card>
    );
};

const Options = ({form}: { form: UseFormReturnType<any> }) => {
    return (
        <Card>
            <h3 className={classes.optionsHeading}><Trans>Options</Trans></h3>
            {form.values.options.length === 0 && (
                <div className={classes.noOptionsMessage}>
                    <Trans>Please add at least one option</Trans>
                </div>
            )}

            {form.values.options.map((_: any, index: number) => {
                const i = index + 1;
                return (
                    <Group wrap={'nowrap'} justify={'space-between'} className={classes.optionRow}>
                        <div className={classes.optionInputWrap}>
                            <TextInput
                                key={index}
                                mt={0}
                                mb={0}
                                {...form.getInputProps(`options.${index}`)}
                                placeholder={t`Option ${i}`}
                                required
                                className={classes.optionInput}
                            />
                        </div>
                        <div className={classes.optionButton}>
                            <Button
                                size='xs'
                                variant="outline"
                                onClick={() => form.setFieldValue('options', form.values.options.filter((_: any, i: number) => i !== index))}
                            >
                                <IconTrash size={16}/>
                            </Button>
                        </div>
                    </Group>
                );
            })}

            <Button
                variant="outline"
                onClick={() => form.setFieldValue('options', [...form.values.options, ''])}
                size="xs"
            >
                {t`Add Option`}
            </Button>
        </Card>
    )
};

interface QuestionFormProps {
    form: UseFormReturnType<any>;
    productCategories?: ProductCategory[];
    questionId?: IdParam;
}

export const QuestionForm = ({form, productCategories, questionId}: QuestionFormProps) => {
    const [showDescription, setShowDescription] = useState(false);

    const belongToOptions: ItemProps[] = [
        {
            icon: <IconReceipt/>,
            label: t`Ask once per order`,
            value: QuestionBelongsToType.ORDER,
            description: t`A single question per order. E.g, What is your shipping address?`,
        },
        {
            icon: <IconUser/>,
            label: t`Ask once per product`,
            value: QuestionBelongsToType.PRODUCT,
            description: t`A single question per product. E.g, What is your t-shirt size?`,
        },
    ];

    const questionTypeOptions: ItemProps[] = [
        {
            icon: <IconForms/>,
            label: t`Single line text box`,
            value: QuestionType.SINGLE_LINE_TEXT,
            description: t`A single line text input`,
        },
        {
            icon: <IconAlignBoxLeftTop/>,
            label: t`Multi line text box`,
            value: QuestionType.MULTI_LINE_TEXT,
            description: t`A multi line text input`,
        },
        {
            icon: <IconSquareCheck/>,
            label: t`Checkboxes`,
            value: QuestionType.CHECKBOX,
            description: t`Checkbox options allow multiple selections`,
        },
        {
            icon: <IconCircleCheck/>,
            label: t`Radio Option`,
            value: QuestionType.RADIO,
            description: t`A Radio option has multiple options but only one can be selected.`,
        },
        {
            icon: <IconSelector/>,
            label: t`Dropdown selection`,
            value: QuestionType.DROPDOWN,
            description: t`A Dropdown input allows only one selection`,
        },
        {
            icon: <IconMapPin/>,
            label: t`Address`,
            value: QuestionType.ADDRESS,
            description: t`Shows common address fields, including country`,
        },
        {
            icon: <IconPhone/>,
            label: t`Phone Number`,
            value: QuestionType.PHONE,
            description: t`A phone number input with basic format validation`,
        },
        {
            icon: <IconCalendar/>,
            label: t`Date`,
            value: QuestionType.DATE,
            description: t`A date input. Perfect for asking for a date of birth etc.`,
        },
        {
            icon: <IconFileTypePdf/>,
            label: t`File (PDF)`,
            value: QuestionType.FILE,
            description: t`Lets buyers upload a PDF document of up to 5 MB, such as a CV.`,
        }
    ];
    const multiAnswerQuestionTypes = [
        QuestionType.CHECKBOX.toString(),
        QuestionType.RADIO.toString(),
        QuestionType.DROPDOWN.toString(),
    ];

    return (
        <>
            <CustomSelect
                optionList={belongToOptions}
                label={t`Who should be asked this question?`}
                required
                form={form}
                name="belongs_to"
            />

            {form.values.belongs_to === QuestionBelongsToType.PRODUCT && (
                <ProductSelector
                    label={t`What products does this code apply to?`}
                    placeholder="Select products"
                    icon={<IconTicket size="1rem"/>}
                    productCategories={productCategories ?? []}
                    form={form}
                    productFieldName="product_ids"
                />
            )}

            <CustomSelect
                optionList={questionTypeOptions}
                label={t`What type of question is this?`}
                required
                form={form}
                name="type"
            />

            <TextInput
                {...form.getInputProps('title')}
                label={t`Question Title`}
                placeholder={t`What time will you be arriving?`}
                required
            />

            {(showDescription || form.values.description) ? (
                <Editor
                    maxLength={10000}
                    editorType={'simple'}
                    error={form.errors.description as string}
                    label={t`Question Description`}
                    description={t`Provide additional context or instructions for this question. Use this field to add terms
                                and conditions, guidelines, or any important information that attendees need to know before answering.`}
                    value={form.values.description}
                    onChange={(value: string) => form.setFieldValue('description', value)}
                />
            ) : (
                <Button
                    variant="transparent"
                    ml={0}
                    pl={0}
                    mb={10}
                    onClick={() => setShowDescription(true)}
                >
                    {t`Add description`}
                </Button>
            )}

            {multiAnswerQuestionTypes.includes(form.values.type) && <Options form={form}/>}

            <Condition form={form} questionId={questionId}/>

            <Switch
                mt={20}
                {...form.getInputProps('required', {type: 'checkbox'})}
                description={t`Mandatory questions must be answered before the customer can checkout.`}
                label={t`Make this question mandatory`}
            />

            <Switch
                mt={20}
                {...form.getInputProps('is_hidden', {type: 'checkbox'})}
                description={t`Hidden questions are only visible to the event organizer and not to the customer.`}
                label={t`Hide this question`}
            />
        </>
    )
}
