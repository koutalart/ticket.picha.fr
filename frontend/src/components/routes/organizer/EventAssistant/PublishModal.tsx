import {FormEvent, useEffect, useState} from "react";
import {t, Trans} from "@lingui/macro";
import {Button, Modal, PasswordInput} from "@mantine/core";
import {IconArrowLeft} from "@tabler/icons-react";
import {NavLink} from "react-router";
import {AuthMode} from "./publish.ts";
import classes from "./EventAssistant.module.scss";

const MIN_PASSWORD_LENGTH = 8;

interface PublishModalProps {
    opened: boolean;
    email: string;
    mode: AuthMode;
    loading: boolean;
    error: string | null;
    onClose: () => void;
    onEditEmail: () => void;
    onSubmit: (password: string) => void;
}

export const PublishModal = ({opened, email, mode, loading, error, onClose, onEditEmail, onSubmit}: PublishModalProps) => {
    const [password, setPassword] = useState('');
    const [localError, setLocalError] = useState<string | null>(null);

    useEffect(() => {
        setLocalError(null);
        if (mode === 'login') setPassword('');
    }, [mode]);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (password.length < MIN_PASSWORD_LENGTH) {
            setLocalError(t`At least 8 characters.`);
            return;
        }
        setLocalError(null);
        onSubmit(password);
    };

    const isLogin = mode === 'login';

    return (
        <Modal opened={opened} onClose={onClose} centered radius={28} padding={32} size="md"
               classNames={{content: classes.modal, header: classes.modalHeader}}
               title={<span className={classes.modalTitle}>
                   {isLogin ? <Trans>You already have an account</Trans> : <Trans>Publish your event</Trans>}
               </span>}>
            <form onSubmit={submit} noValidate>
                <p className={classes.modalText}>
                    {isLogin
                        ? <Trans>This email already has a PICHA Ticket account. Enter your password to publish. Your draft is saved.</Trans>
                        : <Trans>Choose a password to create your account. Your draft is saved.</Trans>}
                </p>
                <div className={classes.modalEmail}>
                    <span><Trans>Email:</Trans> <strong>{email}</strong></span>
                    <button type="button" className={classes.smallLink} onClick={onEditEmail}><Trans>Edit</Trans></button>
                </div>
                <PasswordInput
                    label={isLogin ? t`Password` : t`Password (account creation)`}
                    placeholder={t`8 characters minimum`}
                    size="lg"
                    radius="xl"
                    autoFocus
                    autoComplete={isLogin ? 'current-password' : 'new-password'}
                    classNames={{input: classes.input, label: classes.label}}
                    value={password}
                    error={localError ?? error}
                    onChange={(event) => setPassword(event.currentTarget.value)}
                />
                <Button type="submit" size="lg" radius="xl" fullWidth loading={loading} className={classes.publishButton}>
                    {isLogin ? <Trans>Sign in and publish</Trans> : <Trans>Create my account and publish</Trans>}
                </Button>
                <div className={classes.modalFooter}>
                    <button type="button" className={classes.smallLink} onClick={onClose}>
                        <IconArrowLeft size={14}/> <Trans>Back</Trans>
                    </button>
                    {isLogin && (
                        <NavLink to="/auth/forgot-password" className={classes.smallLink}><Trans>Forgot your password?</Trans></NavLink>
                    )}
                </div>
            </form>
        </Modal>
    );
};
