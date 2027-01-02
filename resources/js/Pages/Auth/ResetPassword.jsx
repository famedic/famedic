import AuthLayout from "@/Layouts/AuthLayout";
import { Button } from "@/Components/Catalyst/button";
import { Field, Label, ErrorMessage } from "@/Components/Catalyst/fieldset";
import { useForm } from "@inertiajs/react";
import { Input } from "@/Components/Catalyst/input";
import { Heading } from "@/Components/Catalyst/heading";
import { Text } from "@/Components/Catalyst/text";
import { ArrowPathIcon } from "@heroicons/react/16/solid";
import { EyeIcon, EyeSlashIcon } from "@heroicons/react/20/solid";
import { useState } from "react";
import PasswordStrengthMeter from "@/Components/Auth/PasswordStrengthMeter";

export default function ResetPassword({ token, email }) {
	const { data, setData, post, processing, errors, reset } = useForm({
		token: token,
		email: email,
		password: "",
		password_confirmation: "",
	});

	const [showPassword, setShowPassword] = useState(false);
	const [showConfirmPassword, setShowConfirmPassword] = useState(false);

	const submit = (e) => {
		e.preventDefault();

		if (!processing) {
			post(route("password.store"), {
				onFinish: () => reset("password", "password_confirmation"),
			});
		}
	};

	return (
		<AuthLayout
			title="Restablecer contraseña"
			header={
				<>
					<Heading>Restablecer contraseña</Heading>

					<Text>
						Para restablecer tu contraseña, por favor ingresa tu
						correo electrónico y la nueva contraseña.
					</Text>
				</>
			}
		>
			<form className="space-y-6" onSubmit={submit}>
				<Field>
					<Label>Correo electrónico</Label>
					<Input
						dusk="email"
						required
						type="email"
						value={data.email}
						autoComplete="username"
						onChange={(e) => setData("email", e.target.value)}
					/>
					{errors.email && (
						<ErrorMessage>{errors.email}</ErrorMessage>
					)}
				</Field>

				<Field>
					<Label>Nueva contraseña</Label>
					<div className="relative">
						<Input
							dusk="password"
							required
							type={showPassword ? "text" : "password"}
							value={data.password}
							autoComplete="new-password"
							onChange={(e) => setData("password", e.target.value)}
							className="pr-10"
						/>
						<button
							type="button"
							className="absolute right-3 top-1/2 -translate-y-1/2 text-gray-500 hover:text-gray-700"
							onClick={() => setShowPassword(!showPassword)}
							aria-label={showPassword ? "Ocultar contraseña" : "Mostrar contraseña"}
						>
							{showPassword ? <EyeSlashIcon className="h-5 w-5" /> : <EyeIcon className="h-5 w-5" />}
						</button>
					</div>
					<PasswordStrengthMeter password={data.password} />
					{errors.password && (
						<ErrorMessage>{errors.password}</ErrorMessage>
					)}
				</Field>

				<Field>
					<Label>Confirma la nueva contraseña</Label>
					<div className="relative">
					<Input
						dusk="passwordConfirmation"
						required
						type={showConfirmPassword ? "text" : "password"}
						value={data.password_confirmation}
						autoComplete="new-password"
						onChange={(e) =>
							setData("password_confirmation", e.target.value)
						}
						className="pr-10"
					/>
					<button
						type="button"
						className="absolute right-3 top-1/2 -translate-y-1/2 text-gray-500 hover:text-gray-700"
						onClick={() => setShowConfirmPassword(!showConfirmPassword)}
						aria-label={showConfirmPassword ? "Ocultar contraseña" : "Mostrar contraseña"}
					>
						{showConfirmPassword ? <EyeSlashIcon className="h-5 w-5" /> : <EyeIcon className="h-5 w-5" />}
					</button>
					</div>
					{errors.password_confirmation && (
						<ErrorMessage>
							{errors.password_confirmation}
						</ErrorMessage>
					)}
				</Field>

				<Button
					dusk="resetPassword"
					className="w-full"
					disabled={processing}
					type="submit"
				>
					Restablecer contraseña
					{processing && <ArrowPathIcon className="animate-spin" />}
				</Button>
			</form>
		</AuthLayout>
	);
}
